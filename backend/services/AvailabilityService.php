<?php
/**
 * How many units of a listing are free. The one rule, with worked examples, is
 * in docs/availability-rules.md.
 *
 * Owner: K.T.D. Rangajeewa. This is only the check that placing a rental
 * request needs; the availability endpoint, blackouts and the locked check on
 * accepting build on it.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AvailabilityModel.php';

final class AvailabilityService
{
    /** Units free on every day of a rental, counting the handover the day before it starts. */
    public static function unitsFreeForRental(int $equipmentId, string $startDate, string $endDate): int
    {
        $handover = (new DateTimeImmutable($startDate))->modify('-1 day')->format('Y-m-d');
        return self::unitsFree($equipmentId, $handover, $endDate);
    }

    /** The most units free on every day from $from to $to (YYYY-MM-DD, both included). */
    public static function unitsFree(int $equipmentId, string $from, string $to, ?int $ignoreRentalId = null): int
    {
        $quantity = AvailabilityModel::quantity($equipmentId);
        if ($quantity === 0) {
            return 0;
        }
        $used = AvailabilityModel::unitsUsed($equipmentId, $from, $to, $ignoreRentalId ?? 0);

        // Use only goes up on a day something begins, so the busiest day is
        // one of those (or the first day of the period).
        $busiest = 0;
        foreach (array_merge([$from], array_column($used, 'first_day')) as $day) {
            $day   = max($day, $from);
            $units = 0;
            foreach ($used as $u) {
                if ($u['first_day'] <= $day && $u['last_day'] >= $day) {
                    $units += (int) $u['units'];
                }
            }
            $busiest = max($busiest, $units);
        }
        return max(0, $quantity - $busiest);
    }
}
