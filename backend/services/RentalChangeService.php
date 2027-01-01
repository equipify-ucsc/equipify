<?php
/**
 * Moving the end of a rental that is already running
 * (docs/rental-api-contract.md, B.3):
 *
 *   request()          the customer asks for a later or an earlier end date
 *   withdraw()         they take that back before it is answered
 *   approve()          the renting party agrees. An early return takes effect at
 *                      once; an extension only when the customer has paid for it,
 *                      and until then its days are held for them
 *   reject()           the renting party says no
 *   applyPaid()        the extension is paid (only from PaymentService)
 *   expireOverdue()    nobody answered, or paid, in time
 *
 * The rental keeps its status the whole time, so this writes nothing to
 * rental_status_log: rental_change_requests is its own history.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/AvailabilityModel.php';
require_once __DIR__ . '/../models/RentalChangeModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/AvailabilityService.php';
require_once __DIR__ . '/DeliveryService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/PricingService.php';

final class RentalChangeService
{
    public const EXTENSION    = 'extension';
    public const EARLY_RETURN = 'early_return';

    /** Results of request() and approve(). */
    public const DONE     = 'done';
    public const MOVED_ON = 'moved_on';
    public const NO_UNITS = 'no_units';

    /**
     * The end dates this customer can ask for now (first and last day, both
     * included; null = no limit), by type. Only a rental that is running and not
     * yet past its end can change, and only one request at a time.
     *
     * @param array<string,mixed> $rental a RentalModel row
     * @return array<string,array{min:string,max:?string}>
     */
    public static function options(array $rental): array
    {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $end   = (string) $rental['end_date'];
        if ($rental['status'] !== 'active' || $end < $today || self::isOpen($rental)) {
            return [];
        }
        $options = [self::EXTENSION => ['min' => self::shift($end, 1), 'max' => null]];

        // A rental always lasts a day at least.
        $min = max($today, self::shift((string) $rental['start_date'], 1));
        $max = self::shift($end, -1);
        if ($min <= $max) {
            $options[self::EARLY_RETURN] = ['min' => $min, 'max' => $max];
        }
        return $options;
    }

    /** Is its latest request still waiting for an answer or for payment? @param array<string,mixed> $rental a RentalModel row */
    public static function isOpen(array $rental): bool
    {
        return $rental['change_status'] === 'pending'
            || ($rental['change_status'] === 'approved' && $rental['change_applied_at'] === null);
    }

    /**
     * What a new end date changes.
     *
     * @param array<string,mixed> $rental a RentalModel row
     * @return array{days:int,amount_lkr:float} both negative for an early return
     */
    public static function price(array $rental, string $newEnd): array
    {
        $diff = (new DateTimeImmutable((string) $rental['end_date']))->diff(new DateTimeImmutable($newEnd));
        $days = $diff->invert === 1 ? -$diff->days : $diff->days;
        return [
            'days'       => $days,
            'amount_lkr' => PricingService::extraDays((float) $rental['daily_rate_lkr'], $days, (int) $rental['units']),
        ];
    }

    /** Are this rental's units free for the days an extension adds? @param array<string,mixed> $rental a RentalModel row */
    public static function isFree(array $rental, string $newEnd): bool
    {
        return AvailabilityService::unitsFree(
            (int) $rental['equipment_id'],
            self::shift((string) $rental['end_date'], 1),
            $newEnd,
            (int) $rental['rental_id']
        ) >= (int) $rental['units'];
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row
     * @param string              $newEnd a day options() allows for this type
     * @return string DONE, or why nothing was changed
     */
    public static function request(array $rental, string $type, string $newEnd, ?string $reason): string
    {
        $rentalId   = (int) $rental['rental_id'];
        $customerId = (int) $rental['customer_id'];

        return self::inTransaction(static function () use ($rentalId, $customerId, $type, $newEnd, $reason): string {
            // Lock first, then look: two tabs can then not both ask.
            RentalModel::lock($rentalId);
            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            $limits = self::options($rental)[$type] ?? null;
            if ($limits === null || $newEnd < $limits['min'] || ($limits['max'] !== null && $newEnd > $limits['max'])) {
                return self::MOVED_ON;
            }
            if ($type === self::EXTENSION && !self::isFree($rental, $newEnd)) {
                return self::NO_UNITS;
            }

            $price = self::price($rental, $newEnd);
            RentalChangeModel::insert($rentalId, $type, (string) $rental['end_date'], $newEnd, $price['amount_lkr'], $reason);

            $what = $type === self::EXTENSION
                ? ' wants to keep ' . $rental['title'] . ' until ' . self::day($newEnd) . ', ' . self::days($price['days'])
                    . ' longer, for LKR ' . self::money($price['amount_lkr'])
                : ' wants to return ' . $rental['title'] . ' on ' . self::day($newEnd) . ', ' . self::days($price['days'])
                    . ' early. LKR ' . self::money($price['amount_lkr']) . ' of the rental fee would be refunded';
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                $type === self::EXTENSION ? 'Extension requested' : 'Early return requested',
                $rental['rental_ref'] . ': ' . self::customerName($rental) . $what . '. Answer by the end of '
                    . self::day(min((string) $rental['end_date'], $newEnd)) . '.'
                    . ($reason === null ? '' : ' Reason: ' . $reason),
                self::ownerLink($rentalId)
            );
            return self::DONE;
        });
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row
     * @param array<string,mixed> $change one of its RentalChangeModel rows
     * @return bool false when it is no longer waiting for an answer (nothing is changed)
     */
    public static function withdraw(array $rental, array $change): bool
    {
        return self::DONE === self::inTransaction(static function () use ($rental, $change): string {
            if (!RentalChangeModel::answer((int) $change['change_request_id'], 'cancelled')) {
                return self::MOVED_ON;
            }
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                self::title($change) . ' withdrawn',
                $rental['rental_ref'] . ': ' . self::customerName($rental) . ' no longer asks to change the end date. '
                    . 'The rental still ends on ' . self::day((string) $rental['end_date']) . '.',
                self::ownerLink((int) $rental['rental_id'])
            );
            return self::DONE;
        });
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForOwner row
     * @param array<string,mixed> $change one of its RentalChangeModel rows
     * @return string DONE, or why nothing was changed
     */
    public static function approve(array $rental, array $change, ?string $note = null): string
    {
        $rentalId = (int) $rental['rental_id'];
        $ownerId  = (int) $rental['owner_id'];
        $listing  = (int) $rental['equipment_id'];
        $changeId = (int) $change['change_request_id'];
        $newEnd   = (string) $change['requested_end_date'];

        return self::inTransaction(static function () use ($rentalId, $ownerId, $listing, $changeId, $newEnd, $change, $note): string {
            // The listing first, like RentalService::accept(): the extra days can
            // then not be given to two people.
            AvailabilityModel::lockListing($listing);
            RentalModel::lock($rentalId);
            $rental = (array) RentalModel::findForOwner($rentalId, $ownerId);
            if ($rental['status'] !== 'active' || (string) $rental['end_date'] !== (string) $change['original_end_date']) {
                return self::MOVED_ON;
            }
            $extends = $change['request_type'] === self::EXTENSION;
            if ($extends && !self::isFree($rental, $newEnd)) {
                return self::NO_UNITS;
            }

            $payBy = $extends ? (new DateTimeImmutable('tomorrow'))->setTime(23, 59, 59)->format('Y-m-d H:i:s') : null;
            if (!RentalChangeModel::answer($changeId, 'approved', $note, $payBy)) {
                return self::MOVED_ON;
            }

            $amount = (float) $change['amount_difference_lkr'];
            if ($extends) {
                $title = 'Extension approved: please pay';
                $body  = $rental['business_name'] . ' agreed that you keep ' . $rental['title'] . ' until ' . self::day($newEnd)
                    . '. Pay LKR ' . self::money($amount) . ' by the end of ' . self::day((string) $payBy)
                    . ' to confirm it. Until then it is still due back on ' . self::day((string) $rental['end_date']) . '.';
            } else {
                self::apply($rental, $change);
                $title = 'Early return approved';
                $body  = $rental['business_name'] . ' agreed that you return ' . $rental['title'] . ' by ' . self::day($newEnd)
                    . '. LKR ' . self::money($amount) . ' of your rental fee will be refunded.';
                // The sandbox moves no money back, so a person has to.
                NotificationService::notifyAdmins(
                    'system',
                    'Early return to refund',
                    $rental['rental_ref'] . ' now ends on ' . self::day($newEnd) . '. Refund LKR ' . self::money($amount)
                        . ' to ' . self::customerName($rental) . ' in PayHere.'
                );
            }
            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                $title,
                $rental['rental_ref'] . ': ' . $body . ($note === null ? '' : ' Message: ' . $note),
                self::customerLink($rentalId)
            );
            return self::DONE;
        });
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForOwner row
     * @param array<string,mixed> $change one of its RentalChangeModel rows
     * @return bool false when it is no longer waiting for an answer (nothing is changed)
     */
    public static function reject(array $rental, array $change, string $note): bool
    {
        return self::DONE === self::inTransaction(static function () use ($rental, $change, $note): string {
            if (!RentalChangeModel::answer((int) $change['change_request_id'], 'rejected', $note)) {
                return self::MOVED_ON;
            }
            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                self::title($change) . ' declined',
                $rental['rental_ref'] . ': ' . $rental['business_name'] . ' could not agree to a new end date for '
                    . $rental['title'] . '. It is still due back on ' . self::day((string) $rental['end_date'])
                    . '. Reason: ' . $note,
                self::customerLink((int) $rental['rental_id'])
            );
            return self::DONE;
        });
    }

    /**
     * The customer has paid for an extension. PaymentService calls it in the
     * transaction that records the payment, and tells both parties itself.
     *
     * @return bool false when it was not waiting for payment any more (nothing is changed)
     */
    public static function applyPaid(int $changeId, int $customerId): bool
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Apply an extension in the transaction that records its payment.');
        }
        $change   = (array) RentalChangeModel::findForCustomer($changeId, $customerId);
        $rentalId = (int) $change['rental_id'];
        RentalModel::lock($rentalId);
        $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
        // No check of pay_by: until it has expired, the days are still held.
        return $rental['status'] === 'active' && self::apply($rental, $change);
    }

    /**
     * Ends every request that can no longer happen. RentalService::
     * expireOverdueDeadlines() runs it along with its own.
     */
    public static function expireOverdue(): void
    {
        foreach (RentalChangeModel::pastDeadline() as $change) {
            self::inTransaction(static function () use ($change): string {
                // False when another request did it first: that one notified.
                if (!RentalChangeModel::expire((int) $change['change_request_id'])) {
                    return self::MOVED_ON;
                }
                $unpaid = $change['status'] === 'approved';
                $still  = ' The end of the rental is still ' . self::day((string) $change['original_end_date']) . '.';
                NotificationService::notify(
                    (int) $change['customer_id'],
                    'rental',
                    self::title($change) . ' expired',
                    $change['rental_ref'] . ': ' . ($unpaid
                        ? 'the extension of ' . $change['title'] . ' was not paid in time, so it does not count.'
                        : 'the renting party did not answer your request for ' . $change['title'] . ' in time.') . $still,
                    self::customerLink((int) $change['rental_id'])
                );
                NotificationService::notify(
                    (int) $change['owner_id'],
                    'rental',
                    self::title($change) . ' expired',
                    $change['rental_ref'] . ': ' . ($unpaid
                        ? 'the customer did not pay for the extension of ' . $change['title'] . ' in time. The extra days are free again.'
                        : 'you did not answer the request for ' . $change['title'] . ' in time.') . $still,
                    self::ownerLink((int) $change['rental_id'])
                );
                return self::DONE;
            });
        }
    }

    // ------------------------------------------------------------- helpers

    /**
     * Gives a locked rental its new end date and price.
     *
     * @param array<string,mixed> $rental
     * @param array<string,mixed> $change
     */
    private static function apply(array $rental, array $change): bool
    {
        if (!RentalChangeModel::markApplied((int) $change['change_request_id'])) {
            return false;
        }
        RentalModel::moveEnd(
            (int) $rental['rental_id'],
            (string) $change['requested_end_date'],
            (string) $change['amount_difference_lkr']
        );
        DeliveryService::returnDateMoved((int) $rental['rental_id']);
        return true;
    }

    /** @param array<string,mixed> $change */
    private static function title(array $change): string
    {
        return $change['request_type'] === self::EXTENSION ? 'Extension' : 'Early return';
    }

    /** @param array<string,mixed> $rental */
    private static function customerName(array $rental): string
    {
        return (string) ($rental['company_name'] ?? $rental['customer_name']);
    }

    private static function customerLink(int $rentalId): string
    {
        return '../Change Dates/index.html?rental=' . $rentalId;
    }

    private static function ownerLink(int $rentalId): string
    {
        return '../Rental Requests/index.html?rental=' . $rentalId;
    }

    private static function shift(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** '5 Nov' for a date or a timestamp. */
    private static function day(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j M');
    }

    /** '3 days', whichever way the end date moves. */
    private static function days(int $days): string
    {
        return abs($days) . (abs($days) === 1 ? ' day' : ' days');
    }

    private static function money(float $amount): string
    {
        return number_format(abs($amount), 2);
    }

    /** Commits when $work returns DONE, rolls back when it returns anything else or throws. */
    private static function inTransaction(callable $work): string
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $result = $work();
            if ($result === self::DONE) {
                $db->commit();
            } else {
                $db->rollBack();
            }
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
