<?php
/**
 * Every change to a rental's status. Each one runs in a transaction that also
 * writes the rental_status_log row and tells the other party, so a rental can
 * never change without its history. The states, who may move them and the
 * deadlines are in docs/rental-api-contract.md, part A.
 *
 *   place()                    -> requested
 *   cancel()                   requested -> cancelled
 *   expireOverdueDeadlines()   requested / accepted / agreement_signed -> expired
 *
 * accept() and reject() (Rangajeewa) belong here too, on top of transition().
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/PlatformSettingModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/AvailabilityService.php';
require_once __DIR__ . '/NotificationService.php';

final class RentalService
{
    /** The first day a rental requested today may start (YYYY-MM-DD). */
    public static function earliestStart(): string
    {
        $days = (int) PlatformSettingModel::value('min_lead_days');
        return (new DateTimeImmutable('today'))->modify('+' . $days . ' days')->format('Y-m-d');
    }

    /**
     * @param array<string,mixed> $listing the equipment row being requested
     * @param array<string,mixed> $request validated fields and price, for RentalModel::insert
     * @return int|null the new rental_id, or null when too few units are free
     */
    public static function place(int $customerId, array $listing, array $request): ?int
    {
        $rentalId = null;
        self::inTransaction(static function () use ($customerId, $listing, $request, &$rentalId): bool {
            $free = AvailabilityService::unitsFreeForRental(
                (int) $request['equipment_id'],
                $request['start_date'],
                $request['end_date']
            );
            if ($free < $request['units']) {
                return false;
            }

            $rentalId = RentalModel::insert($customerId, $request);
            RentalModel::logStatus($rentalId, null, 'requested', $customerId, null);

            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            NotificationService::notify(
                (int) $listing['owner_id'],
                'rental',
                'New rental request',
                $rental['rental_ref'] . ': ' . self::customerName($rental) . ' wants to rent ' . $listing['title']
                    . ' from ' . self::day($request['start_date']) . ' to ' . self::day($request['end_date'])
                    . '. Accept or reject it by the end of ' . self::day($rental['respond_by']) . '.',
                self::ownerLink($rentalId)
            );
            return true;
        });
        return $rentalId;
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row
     * @return bool false when it is no longer waiting for a response (nothing is changed)
     */
    public static function cancel(array $rental, string $reason): bool
    {
        $customerId = (int) $rental['customer_id'];

        return self::inTransaction(static function () use ($rental, $customerId, $reason): bool {
            $changed = self::transition($rental, 'cancelled', $customerId, $reason, ['cancel_reason' => $reason]);
            if (!$changed) {
                return false;
            }
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                'Request cancelled',
                $rental['rental_ref'] . ': ' . self::customerName($rental) . ' cancelled the request for '
                    . $rental['title'] . '. Reason: ' . $reason,
                self::ownerLink((int) $rental['rental_id'])
            );
            return true;
        });
    }

    /**
     * Expires every rental whose response or payment deadline has passed. Runs
     * at the start of every rental read and action, for both parties, so nobody
     * ever sees or acts on a request that is already over.
     */
    public static function expireOverdueDeadlines(): void
    {
        foreach (RentalModel::pastDeadline() as $rental) {
            self::inTransaction(static function () use ($rental): bool {
                $noResponse = $rental['status'] === 'requested';
                $note       = $noResponse ? 'No response by the deadline' : 'Not paid by the deadline';

                // False when another request expired it first: that one notified.
                if (!self::transition($rental, 'expired', null, $note)) {
                    return false;
                }

                $request = $rental['rental_ref'] . ' for ' . $rental['title'];
                NotificationService::notify(
                    (int) $rental['customer_id'],
                    'rental',
                    'Request expired',
                    $noResponse
                        ? $request . ' expired because the renting party did not respond in time. Nothing was charged.'
                        : $request . ' expired because it was not paid in time.',
                    '../Rental History/index.html?rental=' . (int) $rental['rental_id']
                );
                NotificationService::notify(
                    (int) $rental['owner_id'],
                    'rental',
                    'Request expired',
                    $noResponse
                        ? $request . ' expired because you did not respond in time.'
                        : $request . ' expired because the customer did not pay in time. The dates are free again.',
                    self::ownerLink((int) $rental['rental_id'])
                );
                return true;
            });
        }
    }

    // ------------------------------------------------------------- helpers

    /**
     * Writes the new status, its *_at time and the log row together. Call it
     * inside a transaction, and stop (return false) when it returns false.
     *
     * @param array<string,mixed>   $rental  needs rental_id and its current status
     * @param int|null              $actorId null = the system
     * @param array<string,?string> $extra   other columns the change sets, e.g. pay_by
     * @return bool false when the rental is no longer in the status $rental says
     */
    private static function transition(array $rental, string $to, ?int $actorId, ?string $note, array $extra = []): bool
    {
        $rentalId = (int) $rental['rental_id'];
        $from     = (string) $rental['status'];
        if (!RentalModel::changeStatus($rentalId, $from, $to, $extra)) {
            return false;
        }
        RentalModel::logStatus($rentalId, $from, $to, $actorId, $note);
        return true;
    }

    /** @param array<string,mixed> $rental */
    private static function customerName(array $rental): string
    {
        return (string) ($rental['company_name'] ?? $rental['customer_name']);
    }

    private static function ownerLink(int $rentalId): string
    {
        return '../Rental Requests/index.html?rental=' . $rentalId;
    }

    /** '5 Nov' for a date or a timestamp. */
    private static function day(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j M');
    }

    /** Commits when $work returns true, rolls back when it returns false or throws. */
    private static function inTransaction(callable $work): bool
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            if ($work() !== true) {
                $db->rollBack();
                return false;
            }
            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
