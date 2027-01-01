<?php
/**
 * SQL for the `vehicles` table (the delivery fleet of an area).
 *
 * Every query that touches one vehicle also filters on IN_FLEET, so a guessed
 * vehicle_id can never reach another area's fleet.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class VehicleModel
{
    private const COLUMNS =
        'vehicle_id, plate_number, vehicle_type, max_load_kg, cargo_length_m,
         cargo_width_m, status, retired_at, created_at, updated_at';

    /**
     * Whose vehicles a query may see (schema/065): everything in the manager's
     * area, and what they added that is not in an area yet.
     */
    private const IN_FLEET =
        'EXISTS (SELECT 1 FROM area_managers am
                  WHERE am.user_id = :manager_id
                    AND (vehicles.area_id = am.area_id
                         OR (vehicles.area_id IS NULL AND vehicles.managed_by = am.user_id)))';

    /**
     * The whole fleet an area manager works with, retired vehicles included:
     * active first, then newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function allForManager(int $managerId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT ' . self::COLUMNS . '
               FROM vehicles
              WHERE ' . self::IN_FLEET . '
              ORDER BY retired_at IS NOT NULL, vehicle_id DESC'
        );
        $stmt->execute([':manager_id' => $managerId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function findForManager(int $vehicleId, int $managerId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT ' . self::COLUMNS . '
               FROM vehicles
              WHERE vehicle_id = :id AND ' . self::IN_FLEET
        );
        $stmt->execute([':id' => $vehicleId, ':manager_id' => $managerId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Whether any vehicle on the platform (retired ones too) already has this
     * plate. $exceptId leaves out the vehicle being edited.
     */
    public static function plateExists(string $plate, ?int $exceptId = null): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM vehicles
              WHERE plate_number = :plate AND vehicle_id <> :except_id
              LIMIT 1'
        );
        $stmt->execute([':plate' => $plate, ':except_id' => $exceptId ?? 0]);
        return $stmt->fetchColumn() !== false;
    }

    /** Whether this plate belongs to a retired vehicle this manager can restore. */
    public static function plateIsRetiredForManager(string $plate, int $managerId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM vehicles
              WHERE plate_number = :plate AND ' . self::IN_FLEET . '
                AND retired_at IS NOT NULL
              LIMIT 1'
        );
        $stmt->execute([':plate' => $plate, ':manager_id' => $managerId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Adds a vehicle to the area of the manager who enters it.
     *
     * @param array{plate_number:string,vehicle_type:string,max_load_kg:int,
     *              cargo_length_m:string,cargo_width_m:string,status:string} $v
     * @return int the new vehicle_id
     */
    public static function insert(int $managerId, array $v): int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            'INSERT INTO vehicles
                 (managed_by, area_id, plate_number, vehicle_type, max_load_kg,
                  cargo_length_m, cargo_width_m, status)
             VALUES (:added_by, (SELECT area_id FROM area_managers WHERE user_id = :manager_id),
                     :plate, :type, :max_load, :length, :width, :status)'
        );
        $stmt->execute([
            ':added_by'   => $managerId,
            ':manager_id' => $managerId,
            ':plate'      => $v['plate_number'],
            ':type'       => $v['vehicle_type'],
            ':max_load'   => $v['max_load_kg'],
            ':length'     => $v['cargo_length_m'],
            ':width'      => $v['cargo_width_m'],
            ':status'     => $v['status'],
        ]);
        return (int) $db->lastInsertId();
    }

    /**
     * Updates an active vehicle. Retired vehicles are left untouched.
     *
     * @param array{plate_number:string,vehicle_type:string,max_load_kg:int,
     *              cargo_length_m:string,cargo_width_m:string,status:string} $v
     * @return bool false when no active vehicle of this manager has that id
     */
    public static function update(int $vehicleId, int $managerId, array $v): bool
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE vehicles
                SET plate_number   = :plate,
                    vehicle_type   = :type,
                    max_load_kg    = :max_load,
                    cargo_length_m = :length,
                    cargo_width_m  = :width,
                    status         = :status
              WHERE vehicle_id = :id AND ' . self::IN_FLEET . '
                AND retired_at IS NULL'
        );
        $stmt->execute([
            ':plate'      => $v['plate_number'],
            ':type'       => $v['vehicle_type'],
            ':max_load'   => $v['max_load_kg'],
            ':length'     => $v['cargo_length_m'],
            ':width'      => $v['cargo_width_m'],
            ':status'     => $v['status'],
            ':id'         => $vehicleId,
            ':manager_id' => $managerId,
        ]);
        // rowCount() is 0 for a matched row whose values didn't change, so
        // report existence rather than "something changed".
        return $stmt->rowCount() === 1 || self::isActive($vehicleId, $managerId);
    }

    /**
     * Hard-deletes a vehicle. A PDOException (MySQL error 1451) escapes when
     * delivery history still references it; the caller decides what to do.
     *
     * @return bool false when the id isn't this manager's
     */
    public static function delete(int $vehicleId, int $managerId): bool
    {
        $stmt = getDbConnection()->prepare(
            'DELETE FROM vehicles WHERE vehicle_id = :id AND ' . self::IN_FLEET
        );
        $stmt->execute([':id' => $vehicleId, ':manager_id' => $managerId]);
        return $stmt->rowCount() === 1;
    }

    /** Puts the vehicles this manager added before they had an area into this one. */
    public static function placeInArea(int $managerId, int $areaId): void
    {
        getDbConnection()->prepare('UPDATE vehicles SET area_id = ? WHERE managed_by = ? AND area_id IS NULL')
            ->execute([$areaId, $managerId]);
    }

    /** Takes a vehicle out of the active fleet but keeps the row for history. */
    public static function retire(int $vehicleId, int $managerId): bool
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE vehicles SET retired_at = CURRENT_TIMESTAMP
              WHERE vehicle_id = :id AND ' . self::IN_FLEET . '
                AND retired_at IS NULL'
        );
        $stmt->execute([':id' => $vehicleId, ':manager_id' => $managerId]);
        return $stmt->rowCount() === 1;
    }

    /** Brings a retired vehicle back into the fleet as available. */
    public static function restore(int $vehicleId, int $managerId): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE vehicles SET retired_at = NULL, status = 'available'
              WHERE vehicle_id = :id AND " . self::IN_FLEET . "
                AND retired_at IS NOT NULL"
        );
        $stmt->execute([':id' => $vehicleId, ':manager_id' => $managerId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Holds the row until the transaction ends, so two assignments cannot both
     * take the vehicle.
     */
    public static function lock(int $vehicleId): void
    {
        getDbConnection()->prepare('SELECT vehicle_id FROM vehicles WHERE vehicle_id = ? FOR UPDATE')
            ->execute([$vehicleId]);
    }

    /** in_use while the vehicle has a trip to make, available again when it has none. */
    public static function syncInUse(int $vehicleId): void
    {
        getDbConnection()->prepare(
            "UPDATE vehicles v
                SET v.status = IF(EXISTS (SELECT 1 FROM deliveries d
                                           WHERE d.vehicle_id = v.vehicle_id
                                             AND d.status IN ('assigned', 'picked_up', 'in_transit')),
                                  'in_use', 'available')
              WHERE v.vehicle_id = ? AND v.status <> 'maintenance'"
        )->execute([$vehicleId]);
    }

    private static function isActive(int $vehicleId, int $managerId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM vehicles
              WHERE vehicle_id = :id AND ' . self::IN_FLEET . '
                AND retired_at IS NULL'
        );
        $stmt->execute([':id' => $vehicleId, ':manager_id' => $managerId]);
        return $stmt->fetchColumn() !== false;
    }
}
