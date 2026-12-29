<?php
/**
 * SQL for the `deliveries` and `delivery_status_log` tables. Only place that
 * reads/writes them.
 *
 * Area manager queries (…ForArea) always filter on area_id, so a manager only
 * ever sees the trips of their own area.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DeliveryModel
{
    /** A trip with the rental, both parties, and who is assigned to it. */
    private const SELECT =
        'SELECT d.*, r.rental_ref, r.units, r.start_date, r.end_date, e.title AS equipment_title,
                rp.business_name AS owner_name, COALESCE(cu.company_name, u.full_name) AS customer_name,
                v.plate_number AS vehicle_plate_number, dp.full_name AS delivery_person_name
           FROM deliveries d
           JOIN rentals r          ON r.rental_id = d.rental_id
           JOIN equipment e        ON e.equipment_id = r.equipment_id
           JOIN renting_parties rp ON rp.user_id = e.owner_id
           JOIN customers cu       ON cu.user_id = r.customer_id
           JOIN users u            ON u.user_id = r.customer_id
      LEFT JOIN vehicles v         ON v.vehicle_id = d.vehicle_id
      LEFT JOIN users dp           ON dp.user_id = d.delivery_personnel_id';

    /**
     * Adds the outbound trip of a rental that has just been paid, routed to the
     * area that covers the pickup district (NULL when none does yet). Needs a
     * transaction: the reference is built from the new id.
     *
     * @return int|null the new delivery_id, or null when there is nothing to
     *         add: self pickup, not paid, or the trip is already there
     */
    public static function createFromRental(int $rentalId): ?int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            "INSERT INTO deliveries
                 (rental_id, trip_type, area_id, pickup_address, pickup_district,
                  dropoff_address, dropoff_district, contact_name, contact_phone)
             SELECT r.rental_id, 'outbound', ad.area_id, e.address, e.district,
                    r.delivery_address, r.delivery_district, r.onsite_contact_name, r.onsite_contact_phone
               FROM rentals r
               JOIN equipment e            ON e.equipment_id = r.equipment_id
               LEFT JOIN area_districts ad ON ad.district = e.district
              WHERE r.rental_id = :id
                AND r.status = 'paid'
                AND r.logistics = 'platform_delivery'
                AND NOT EXISTS (SELECT 1 FROM deliveries d
                                 WHERE d.rental_id = r.rental_id AND d.trip_type = 'outbound')"
        );
        $stmt->execute([':id' => $rentalId]);
        if ($stmt->rowCount() === 0) {
            return null;
        }
        $deliveryId = (int) $db->lastInsertId();

        $db->prepare(
            "UPDATE deliveries SET delivery_ref = CONCAT('DL-', LPAD(delivery_id, 6, '0')) WHERE delivery_id = ?"
        )->execute([$deliveryId]);
        self::logStatus($deliveryId, null, 'pending', null, null);
        return $deliveryId;
    }

    /** @param int|null $changedBy null = the system */
    public static function logStatus(int $deliveryId, ?string $from, string $to, ?int $changedBy, ?string $note): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO delivery_status_log (delivery_id, from_status, to_status, changed_by, note)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$deliveryId, $from, $to, $changedBy, $note]);
    }

    /** @return array<string,mixed>|null */
    public static function find(int $deliveryId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . ' WHERE d.delivery_id = :id');
        $stmt->execute([':id' => $deliveryId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Gives an area the pending trips that were waiting for one, now that it
     * covers their pickup district.
     *
     * @return int how many
     */
    public static function routeWaiting(int $areaId): int
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE deliveries d
               JOIN area_districts ad ON ad.district = d.pickup_district
                SET d.area_id = ad.area_id
              WHERE ad.area_id = :area_id AND d.area_id IS NULL AND d.status = 'pending'"
        );
        $stmt->execute([':area_id' => $areaId]);
        return $stmt->rowCount();
    }

    /**
     * @param string $status '' = every status
     * @return array<int,array<string,mixed>> the soonest rental first
     */
    public static function pageForArea(int $areaId, string $status, int $limit, int $offset): array
    {
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE d.area_id = ?' . ($status === '' ? '' : ' AND d.status = ?') . '
              ORDER BY r.start_date, d.delivery_id
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($status === '' ? [$areaId] : [$areaId, $status]);
        return $stmt->fetchAll();
    }

    /** @return array<string,int> status => count, only for statuses that have trips */
    public static function statusCountsForArea(int $areaId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT status, COUNT(*) AS n FROM deliveries WHERE area_id = :area_id GROUP BY status'
        );
        $stmt->execute([':area_id' => $areaId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
