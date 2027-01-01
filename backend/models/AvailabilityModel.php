<?php
/**
 * SQL behind AvailabilityService: the units of a listing that are taken, from
 * `rentals`, extensions that wait for payment and `equipment_blackouts`.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class AvailabilityModel
{
    /**
     * Everything that uses units between two days (both included). Which
     * statuses hold stock, and why a rental starts a day early, is explained
     * in docs/availability-rules.md.
     *
     * @return array<int,array{first_day:string,last_day:string,units:int|string}>
     */
    public static function unitsUsed(int $equipmentId, string $from, string $to, int $ignoreRentalId): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT first_day, last_day, units FROM (
                 SELECT start_date - INTERVAL 1 DAY AS first_day,
                        IF(status IN ('active', 'overdue', 'returned'),
                           GREATEST(end_date, CURDATE()), end_date) AS last_day,
                        units
                   FROM rentals
                  WHERE equipment_id = :rental_equipment_id
                    AND status IN ('accepted', 'agreement_signed', 'paid', 'active', 'overdue', 'returned')
                    AND rental_id <> :ignore_rental_id
                 UNION ALL
                 SELECT GREATEST(c.original_end_date, CURDATE()) + INTERVAL 1 DAY, c.requested_end_date, r.units
                   FROM rental_change_requests c
                   JOIN rentals r ON r.rental_id = c.rental_id
                  WHERE r.equipment_id = :extended_equipment_id
                    AND c.request_type = 'extension' AND c.status = 'approved' AND c.applied_at IS NULL
                    AND c.rental_id <> :ignore_extended_id
                 UNION ALL
                 SELECT start_date, end_date, units_blocked
                   FROM equipment_blackouts
                  WHERE equipment_id = :blackout_equipment_id
             ) AS used
             WHERE first_day <= :to_day AND last_day >= :from_day"
        );
        $stmt->execute([
            ':rental_equipment_id'   => $equipmentId,
            ':ignore_rental_id'      => $ignoreRentalId,
            ':extended_equipment_id' => $equipmentId,
            ':ignore_extended_id'    => $ignoreRentalId,
            ':blackout_equipment_id' => $equipmentId,
            ':to_day'                => $to,
            ':from_day'              => $from,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Makes everyone else who wants to commit units of this listing wait until
     * the current transaction ends. It has to be the transaction's first query:
     * InnoDB fixes what the later reads can see at the first plain SELECT.
     */
    public static function lockListing(int $equipmentId): void
    {
        $stmt = getDbConnection()->prepare(
            'SELECT equipment_id FROM equipment WHERE equipment_id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $equipmentId]);
        $stmt->fetchAll();
    }

    /** Units a listing has when nothing is booked; 0 unless its status is 'available'. */
    public static function quantity(int $equipmentId): int
    {
        $stmt = getDbConnection()->prepare(
            "SELECT quantity FROM equipment WHERE equipment_id = :id AND status = 'available'"
        );
        $stmt->execute([':id' => $equipmentId]);
        return (int) $stmt->fetchColumn();
    }
}
