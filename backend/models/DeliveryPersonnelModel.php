<?php
/**
 * SQL for the `delivery_personnel` subtype table (1:0..1 on users.user_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DeliveryPersonnelModel
{
    /**
     * Whose staff a query may see (schema/065): everybody in the manager's area,
     * and the ones they registered who are not in an area yet.
     */
    private const OF_MANAGER =
        'JOIN area_managers am ON am.user_id = ?
                              AND (dp.area_id = am.area_id OR (dp.area_id IS NULL AND dp.registered_by = am.user_id))';

    /**
     * Inserts the subtype row, in the area of the manager who registers them. Does
     * not manage a transaction: the caller (a service) wraps this with the `users`
     * insert.
     *
     * @param array{driving_license_no:string,license_class:string,license_expiry:string} $d
     */
    public static function insert(int $userId, int $registeredBy, array $d): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO delivery_personnel
                 (user_id, registered_by, area_id, driving_license_no, license_class, license_expiry)
             VALUES (:user_id, :registered_by, (SELECT area_id FROM area_managers WHERE user_id = :manager_id),
                     :license_no, :license_class, :license_expiry)'
        );
        $stmt->execute([
            ':user_id'        => $userId,
            ':registered_by'  => $registeredBy,
            ':manager_id'     => $registeredBy,
            ':license_no'     => $d['driving_license_no'],
            ':license_class'  => $d['license_class'],
            ':license_expiry' => $d['license_expiry'],
        ]);
    }

    public static function licenseExists(string $licenseNo): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM delivery_personnel WHERE driving_license_no = :no LIMIT 1'
        );
        $stmt->execute([':no' => $licenseNo]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * The roster of one area manager: an area manager never sees another area's
     * personnel.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function allForManager(int $areaManagerId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.district,
                    dp.driving_license_no, dp.license_class, dp.license_expiry,
                    dp.availability_status, u.account_status, u.created_at
               FROM delivery_personnel dp
               ' . self::OF_MANAGER . '
               JOIN users u ON u.user_id = dp.user_id
              ORDER BY u.created_at DESC'
        );
        $stmt->execute([$areaManagerId]);
        return $stmt->fetchAll();
    }

    /**
     * One person of that roster, with their area and who registered them. The
     * `users` part comes from UserModel::findAccount.
     *
     * @return array<string,mixed>|null
     */
    public static function findForManager(int $userId, int $areaManagerId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT dp.driving_license_no, dp.license_class, dp.license_expiry, dp.availability_status,
                    dp.bio, dp.years_experience, dp.vehicle_type, dp.avg_rating, dp.rating_count,
                    a.name AS area_name, r.full_name AS registered_by_name
               FROM delivery_personnel dp
               ' . self::OF_MANAGER . '
               JOIN users r      ON r.user_id = dp.registered_by
               LEFT JOIN areas a ON a.area_id = dp.area_id
              WHERE dp.user_id = ?'
        );
        $stmt->execute([$areaManagerId, $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Puts the people this manager registered before they had an area into this one. */
    public static function placeInArea(int $areaManagerId, int $areaId): void
    {
        getDbConnection()->prepare('UPDATE delivery_personnel SET area_id = ? WHERE registered_by = ? AND area_id IS NULL')
            ->execute([$areaId, $areaManagerId]);
    }

    /** Use DeliveryService::setAvailability, which checks their trips first. */
    public static function setAvailability(int $userId, string $status): void
    {
        getDbConnection()->prepare('UPDATE delivery_personnel SET availability_status = ? WHERE user_id = ?')
            ->execute([$status, $userId]);
    }

    /**
     * Holds the row until the transaction ends, so two assignments cannot both
     * take the person.
     */
    public static function lock(int $userId): void
    {
        getDbConnection()->prepare('SELECT user_id FROM delivery_personnel WHERE user_id = ? FOR UPDATE')
            ->execute([$userId]);
    }

    /** @param array{bio:?string,years_experience:?int,vehicle_type:?string} $d */
    public static function updateDetails(int $userId, array $d): void
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE delivery_personnel
                SET bio = :bio, years_experience = :years_experience, vehicle_type = :vehicle_type
              WHERE user_id = :id'
        );
        $stmt->execute([
            ':bio'              => $d['bio'],
            ':years_experience' => $d['years_experience'],
            ':vehicle_type'     => $d['vehicle_type'],
            ':id'               => $userId,
        ]);
    }

    public static function setRating(int $userId, string $average, int $count): void
    {
        getDbConnection()->prepare('UPDATE delivery_personnel SET avg_rating = ?, rating_count = ? WHERE user_id = ?')
            ->execute([$average, $count, $userId]);
    }

    /** The subtype row for a profile page (the `users` part comes from UserModel::findAccount). */
    public static function findDetails(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT driving_license_no, license_class, license_expiry, availability_status,
                    bio, years_experience, vehicle_type, avg_rating, rating_count
               FROM delivery_personnel WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
