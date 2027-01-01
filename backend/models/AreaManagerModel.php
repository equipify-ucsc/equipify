<?php
/**
 * SQL for the `area_managers` subtype table (1:0..1 on users.user_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class AreaManagerModel
{
    public static function insert(int $userId, int $registeredBy): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO area_managers (user_id, registered_by) VALUES (:user_id, :registered_by)'
        );
        $stmt->execute([':user_id' => $userId, ':registered_by' => $registeredBy]);
    }

    /**
     * The district the area manager covers, or null if the user is not an area
     * manager. Staff they register inherit it, since neither registration form
     * asks for a district.
     */
    public static function districtOf(int $userId): ?string
    {
        $stmt = getDbConnection()->prepare(
            'SELECT u.district
               FROM area_managers am
               JOIN users u ON u.user_id = am.user_id
              WHERE am.user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $district = $stmt->fetchColumn();
        return $district === false || $district === null ? null : (string) $district;
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        return getDbConnection()->query(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.district, u.account_status, u.created_at,
                    am.area_id, a.name AS area_name
               FROM area_managers am
               JOIN users u      ON u.user_id = am.user_id
               LEFT JOIN areas a ON a.area_id = am.area_id
              ORDER BY u.created_at DESC'
        )->fetchAll();
    }

    public static function exists(int $userId): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM area_managers WHERE user_id = :id');
        $stmt->execute([':id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param int|null $areaId null = no area */
    public static function setArea(int $userId, ?int $areaId): void
    {
        $stmt = getDbConnection()->prepare('UPDATE area_managers SET area_id = :area_id WHERE user_id = :id');
        $stmt->execute([':area_id' => $areaId, ':id' => $userId]);
    }

    /** @return array{area_id:int|string,name:string}|null null when they have not been given one */
    public static function areaOf(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT a.area_id, a.name
               FROM area_managers am
               JOIN areas a ON a.area_id = am.area_id
              WHERE am.user_id = :id'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** The managers to tell about something in an area. @return int[] */
    public static function activeInArea(int $areaId): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT am.user_id
               FROM area_managers am
               JOIN users u ON u.user_id = am.user_id
              WHERE am.area_id = :area_id AND u.account_status = 'active'
              ORDER BY am.user_id"
        );
        $stmt->execute([':area_id' => $areaId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
