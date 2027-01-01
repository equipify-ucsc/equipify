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
     * Everything that uses units of one listing between two days (both included).
     *
     * @return array<int,array{first_day:string,last_day:string,units:int|string}>
     */
    public static function unitsUsed(int $equipmentId, string $from, string $to, int $ignoreRentalId): array
    {
        [$sql, $bind] = self::used($equipmentId, $from, $to, $ignoreRentalId);
        $stmt = getDbConnection()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * unitsUsed() for every listing at once, each row with the listing's quantity.
     *
     * @return array<int,array<int,array<string,mixed>>> equipment_id => its rows; a listing nobody uses is not in it
     */
    public static function unitsUsedByListing(string $from, string $to): array
    {
        [$sql, $bind] = self::used(null, $from, $to, 0);
        $stmt = getDbConnection()->prepare(
            'SELECT u.equipment_id, u.first_day, u.last_day, u.units, e.quantity
               FROM (' . $sql . ') AS u
               JOIN equipment e ON e.equipment_id = u.equipment_id'
        );
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_GROUP);
    }

    /**
     * The query both of them share. Which statuses hold stock, and why a rental
     * starts a day early, is explained in docs/availability-rules.md.
     *
     * @param int|null $equipmentId null = every listing
     * @return array{0:string,1:array<int,int|string>} the SQL and its values
     */
    private static function used(?int $equipmentId, string $from, string $to, int $ignoreRentalId): array
    {
        $listing = $equipmentId === null ? '' : ' AND %s.equipment_id = ?';
        $id      = $equipmentId === null ? [] : [$equipmentId];
        $sql = "SELECT equipment_id, first_day, last_day, units FROM (
                 SELECT r.equipment_id, r.start_date - INTERVAL 1 DAY AS first_day,
                        IF(r.status IN ('active', 'overdue', 'returned'),
                           GREATEST(r.end_date, CURDATE()), r.end_date) AS last_day,
                        r.units
                   FROM rentals r
                  WHERE r.status IN ('accepted', 'agreement_signed', 'paid', 'active', 'overdue', 'returned')
                    AND r.rental_id <> ?" . sprintf($listing, 'r') . "
                 UNION ALL
                 SELECT r.equipment_id, GREATEST(c.original_end_date, CURDATE()) + INTERVAL 1 DAY,
                        c.requested_end_date, r.units
                   FROM rental_change_requests c
                   JOIN rentals r ON r.rental_id = c.rental_id
                  WHERE c.request_type = 'extension' AND c.status = 'approved' AND c.applied_at IS NULL
                    AND c.rental_id <> ?" . sprintf($listing, 'r') . "
                 UNION ALL
                 SELECT b.equipment_id, b.start_date, b.end_date, b.units_blocked
                   FROM equipment_blackouts b
                  WHERE 1 = 1" . sprintf($listing, 'b') . "
             ) AS used
             WHERE first_day <= ? AND last_day >= ?";
        return [$sql, array_merge([$ignoreRentalId], $id, [$ignoreRentalId], $id, $id, [$to, $from])];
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
