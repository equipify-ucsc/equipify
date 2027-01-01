<?php
/**
 * How many units of a listing are free. The one rule, with worked examples, is
 * in docs/availability-rules.md.
 *
 * Owner: K.T.D. Rangajeewa. Placing and accepting a request, extensions and the
 * Browsing page use it; the availability endpoint and blackouts build on it.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AvailabilityModel.php';

final class AvailabilityService
{
    /** Units free on every day of a rental, counting the handover the day before it starts. */
    public static function unitsFreeForRental(int $equipmentId, string $startDate, string $endDate): int
    {
        return self::unitsFree($equipmentId, self::handoverDay($startDate), $endDate);
    }

    /**
     * The listings without a single unit left for a rental on these dates:
     * unitsFreeForRental() for all of them in one query. It says nothing about
     * their status, so a listing in maintenance is only in it when it is booked too.
     *
     * @return int[] equipment ids
     */
    public static function bookedOutForRental(string $startDate, string $endDate): array
    {
        return self::bookedOut(self::handoverDay($startDate), $endDate);
    }

    /** The listings whose units are all in use today. @return int[] equipment ids */
    public static function bookedOutToday(): array
    {
        static $ids = null; // the same for the whole request
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        return $ids ??= self::bookedOut($today, $today);
    }

    /** The most units free on every day from $from to $to (YYYY-MM-DD, both included). */
    public static function unitsFree(int $equipmentId, string $from, string $to, ?int $ignoreRentalId = null): int
    {
        $quantity = AvailabilityModel::quantity($equipmentId);
        if ($quantity === 0) {
            return 0;
        }
        $used = AvailabilityModel::unitsUsed($equipmentId, $from, $to, $ignoreRentalId ?? 0);
        return max(0, $quantity - self::mostUsed($used, $from));
    }

    /** @return int[] */
    private static function bookedOut(string $from, string $to): array
    {
        $ids = [];
        foreach (AvailabilityModel::unitsUsedByListing($from, $to) as $equipmentId => $used) {
            if (self::mostUsed($used, $from) >= (int) $used[0]['quantity']) {
                $ids[] = (int) $equipmentId;
            }
        }
        return $ids;
    }

    /**
     * The most units in use on any one day.
     *
     * @param array<int,array<string,mixed>> $used one listing's rows from AvailabilityModel
     */
    private static function mostUsed(array $used, string $from): int
    {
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
        return $busiest;
    }

    /** Equipment changes hands the day before a rental starts. */
    private static function handoverDay(string $startDate): string
    {
        return (new DateTimeImmutable($startDate))->modify('-1 day')->format('Y-m-d');
    }
}
