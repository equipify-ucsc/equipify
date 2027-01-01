<?php
/**
 * Every change to a rental's status. Each one runs in a transaction that also
 * writes the rental_status_log row and tells the other party, so a rental can
 * never change without its history. The states, who may move them and the
 * deadlines are in docs/rental-api-contract.md, part A.
 *
 *   place()                    -> requested
 *   cancel()                   requested -> cancelled
 *   accept()                   requested -> accepted, and writes the agreement
 *   reject()                   requested -> rejected
 *   sign()                     accepted -> agreement_signed
 *   markPaid()                 agreement_signed -> paid (only from PaymentService)
 *   markActive()               paid -> active (only from HandoverService)
 *   markReturned()             active / overdue -> returned (only from HandoverService)
 *   close()                    returned -> closed, once the deposit is settled
 *   expireOverdueDeadlines()   requested / accepted / agreement_signed -> expired
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/AvailabilityModel.php';
require_once __DIR__ . '/../models/PlatformSettingModel.php';
require_once __DIR__ . '/../models/RentalAgreementModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/AgreementService.php';
require_once __DIR__ . '/AvailabilityService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/RentalChangeService.php';

final class RentalService
{
    /** Results of accept(). */
    public const ACCEPTED        = 'accepted';
    public const ALREADY_DECIDED = 'already_decided';
    public const NO_UNITS        = 'no_units';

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
     * Holds the units for the customer, starts their payment deadline (the end
     * of tomorrow) and writes the agreement they have to sign.
     *
     * @param array<string,mixed> $rental a RentalModel::findForOwner row
     * @return string ACCEPTED, or why nothing was changed
     */
    public static function accept(array $rental): string
    {
        $rentalId = (int) $rental['rental_id'];
        $result   = self::ALREADY_DECIDED;

        self::inTransaction(static function () use ($rental, $rentalId, &$result): bool {
            // Lock first, then look: two requests for the last unit can then
            // never both be accepted.
            AvailabilityModel::lockListing((int) $rental['equipment_id']);
            $free = AvailabilityService::unitsFreeForRental(
                (int) $rental['equipment_id'],
                (string) $rental['start_date'],
                (string) $rental['end_date']
            );
            if ($free < (int) $rental['units']) {
                $result = self::NO_UNITS;
                return false;
            }

            $payBy = (new DateTimeImmutable('tomorrow'))->setTime(23, 59, 59)->format('Y-m-d H:i:s');
            if (!self::transition($rental, 'accepted', (int) $rental['owner_id'], null, ['pay_by' => $payBy])) {
                return false;
            }
            AgreementService::createFor($rentalId);

            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                'Request accepted',
                $rental['rental_ref'] . ': ' . $rental['business_name'] . ' accepted your request for '
                    . $rental['title'] . '. Sign the agreement and pay by the end of ' . self::day($payBy) . '.',
                self::agreementLink($rentalId)
            );
            $result = self::ACCEPTED;
            return true;
        });
        return $result;
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForOwner row
     * @return bool false when it is no longer waiting for a response (nothing is changed)
     */
    public static function reject(array $rental, string $reason): bool
    {
        return self::inTransaction(static function () use ($rental, $reason): bool {
            $ownerId = (int) $rental['owner_id'];
            if (!self::transition($rental, 'rejected', $ownerId, $reason, ['reject_reason' => $reason])) {
                return false;
            }
            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                'Request rejected',
                $rental['rental_ref'] . ': ' . $rental['business_name'] . ' could not accept your request for '
                    . $rental['title'] . '. Reason: ' . $reason,
                self::customerLink((int) $rental['rental_id'])
            );
            return true;
        });
    }

    /**
     * Signs the agreement. Only call it once the emailed code has been checked.
     *
     * @param array<string,mixed> $rental    a RentalModel::findForCustomer row
     * @param array<string,mixed> $agreement its RentalAgreementModel row
     * @param string              $ip        where the customer signed from
     * @return bool false when it is no longer waiting for a signature (nothing is changed)
     */
    public static function sign(array $rental, array $agreement, string $ip): bool
    {
        $rentalId   = (int) $rental['rental_id'];
        $customerId = (int) $rental['customer_id'];
        if (!AgreementService::isIntact($agreement)) {
            throw new RuntimeException('The agreement text of rental ' . $rentalId . ' does not match its fingerprint.');
        }

        return self::inTransaction(static function () use ($rental, $rentalId, $customerId, $ip): bool {
            if (!self::transition($rental, 'agreement_signed', $customerId, null)
                || !RentalAgreementModel::markSigned($rentalId, $customerId, $ip)) {
                return false;
            }
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                'Agreement signed',
                $rental['rental_ref'] . ': ' . self::customerName($rental) . ' signed the agreement for '
                    . $rental['title'] . '. They have until the end of ' . self::day((string) $rental['pay_by'])
                    . ' to pay.',
                self::ownerLink($rentalId)
            );
            NotificationService::notify(
                $customerId,
                'payment',
                'Payment due',
                $rental['rental_ref'] . ': you signed the agreement for ' . $rental['title'] . '. Pay LKR '
                    . number_format((float) $rental['total_lkr'], 2) . ' by the end of '
                    . self::day((string) $rental['pay_by']) . ', or the request is cancelled.',
                '../Payment/index.html?rental=' . $rentalId
            );
            return true;
        });
    }

    /**
     * The customer has paid. PaymentService calls it in the transaction that
     * records the payment, and tells both parties itself.
     *
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row
     * @return bool false when it was not waiting for payment (nothing is changed)
     */
    public static function markPaid(array $rental): bool
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Mark a rental paid in the transaction that records its payment.');
        }
        return $rental['status'] === 'agreement_signed' && self::transition($rental, 'paid', null, null);
    }

    /**
     * The customer has the equipment. HandoverService calls it in the
     * transaction that uses up the handover code. Tells both parties.
     *
     * @param array<string,mixed> $rental  a RentalModel row
     * @param int                 $actorId who typed the code in
     * @return bool false when it was not waiting for a handover (nothing is changed)
     */
    public static function markActive(array $rental, int $actorId): bool
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Mark a rental active in the transaction that uses its handover code.');
        }
        if ($rental['status'] !== 'paid' || !self::transition($rental, 'active', $actorId, null)) {
            return false;
        }

        $rentalId = (int) $rental['rental_id'];
        $end      = self::day((string) $rental['end_date']);
        NotificationService::notify(
            (int) $rental['customer_id'],
            'rental',
            'Rental started',
            $rental['rental_ref'] . ': you have received ' . $rental['title'] . '. Return it by ' . $end
                . '. Before then, choose how: take it back yourself, or have Equipify collect it.',
            self::returnLink($rentalId)
        );
        NotificationService::notify(
            (int) $rental['owner_id'],
            'rental',
            'Equipment handed over',
            $rental['rental_ref'] . ': ' . self::customerName($rental) . ' has received ' . $rental['title']
                . '. The rental is active until ' . $end . '.',
            self::ownerLink($rentalId)
        );
        return true;
    }

    /**
     * The customer has given the equipment back. HandoverService calls it in the
     * transaction that uses up the return code. Tells both parties.
     *
     * @param array<string,mixed> $rental  a RentalModel row
     * @param int                 $actorId who typed the code in
     * @return bool false when it was not out on rent (nothing is changed)
     */
    public static function markReturned(array $rental, int $actorId): bool
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Mark a rental returned in the transaction that uses its return code.');
        }
        if (!in_array($rental['status'], ['active', 'overdue'], true)
            || !self::transition($rental, 'returned', $actorId, null)) {
            return false;
        }

        $rentalId  = (int) $rental['rental_id'];
        RentalChangeModel::expireOpenOf($rentalId);
        $collected = $rental['return_logistics'] === 'platform_return';
        NotificationService::notify(
            (int) $rental['customer_id'],
            'rental',
            'Equipment returned',
            $rental['rental_ref'] . ': you have given back ' . $rental['title'] . '. ' . $rental['business_name']
                . ' inspects it next, and then your deposit is settled.',
            self::returnLink($rentalId)
        );
        NotificationService::notify(
            (int) $rental['owner_id'],
            'rental',
            'Equipment returned',
            $rental['rental_ref'] . ': ' . self::customerName($rental) . ' has given back ' . $rental['title'] . '. '
                . ($collected ? 'Equipify is bringing it to you. Inspect it when it arrives.' : 'Inspect it now.'),
            self::ownerLink($rentalId)
        );
        return true;
    }

    /**
     * The rental is over: the equipment is inspected and nothing of the deposit
     * is held any more. Whoever settles the deposit calls it in the same
     * transaction, and tells both parties what happened to the money.
     *
     * @param array<string,mixed> $rental  a RentalModel row
     * @param int                 $actorId the renting party, or the admin who settled a claim
     * @return bool false when it was not waiting for this (nothing is changed)
     */
    public static function close(array $rental, int $actorId, ?string $note = null): bool
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Close a rental in the transaction that settles its deposit.');
        }
        return $rental['status'] === 'returned' && self::transition($rental, 'closed', $actorId, $note);
    }

    /**
     * Expires every rental whose response or payment deadline has passed, and
     * every request to change the dates of one. Runs at the start of every rental
     * read and action, for both parties, so nobody ever sees or acts on a request
     * that is already over.
     */
    public static function expireOverdueDeadlines(): void
    {
        RentalChangeService::expireOverdue();
        foreach (RentalModel::pastDeadline() as $rental) {
            self::inTransaction(static function () use ($rental): bool {
                $noResponse = $rental['status'] === 'requested';
                $note       = $noResponse ? 'No response by the deadline' : 'Not paid by the deadline';

                // False when another request expired it first: that one notified.
                if (!self::transition($rental, 'expired', null, $note)) {
                    return false;
                }
                RentalAgreementModel::voidUnsigned((int) $rental['rental_id']);

                $request = $rental['rental_ref'] . ' for ' . $rental['title'];
                NotificationService::notify(
                    (int) $rental['customer_id'],
                    'rental',
                    'Request expired',
                    $noResponse
                        ? $request . ' expired because the renting party did not respond in time. Nothing was charged.'
                        : $request . ' expired because it was not paid in time.',
                    self::customerLink((int) $rental['rental_id'])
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

    private static function customerLink(int $rentalId): string
    {
        return '../Rental History/index.html?rental=' . $rentalId;
    }

    private static function returnLink(int $rentalId): string
    {
        return '../Return/index.html?rental=' . $rentalId;
    }

    private static function agreementLink(int $rentalId): string
    {
        return '../Agreement/index.html?rental=' . $rentalId;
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
