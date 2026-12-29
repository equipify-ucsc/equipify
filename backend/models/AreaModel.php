<?php
/**
 * SQL for the `areas` and `area_districts` tables. Only place that
 * reads/writes them.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class AreaModel
{
    /** Every area with the districts it covers, by name. @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        $areas = getDbConnection()->query(
            'SELECT area_id, name, description, is_active FROM areas ORDER BY is_active DESC, name'
        )->fetchAll();
        $districts = getDbConnection()->query(
            'SELECT area_id, district FROM area_districts ORDER BY district'
        )->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);

        return array_map(
            static fn (array $area): array => $area + ['districts' => $districts[$area['area_id']] ?? []],
            $areas
        );
    }

    /** @return array<string,mixed>|null */
    public static function find(int $areaId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT area_id, name, description, is_active FROM areas WHERE area_id = :id'
        );
        $stmt->execute([':id' => $areaId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function nameTaken(string $name, int $exceptAreaId): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM areas WHERE name = :name AND area_id <> :id');
        $stmt->execute([':name' => $name, ':id' => $exceptAreaId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string,string> district => the other area that already covers it */
    public static function districtsOfOthers(int $exceptAreaId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT d.district, a.name
               FROM area_districts d
               JOIN areas a ON a.area_id = d.area_id
              WHERE d.area_id <> :id'
        );
        $stmt->execute([':id' => $exceptAreaId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** @return int the new area_id */
    public static function insert(string $name, ?string $description): int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare('INSERT INTO areas (name, description) VALUES (:name, :description)');
        $stmt->execute([':name' => $name, ':description' => $description]);
        return (int) $db->lastInsertId();
    }

    public static function update(int $areaId, string $name, ?string $description, bool $isActive): void
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE areas SET name = :name, description = :description, is_active = :is_active WHERE area_id = :id'
        );
        $stmt->execute([
            ':name'        => $name,
            ':description' => $description,
            ':is_active'   => (int) $isActive,
            ':id'          => $areaId,
        ]);
    }

    /** @param string[] $districts replaces the ones it covered before */
    public static function setDistricts(int $areaId, array $districts): void
    {
        $db = getDbConnection();
        $db->prepare('DELETE FROM area_districts WHERE area_id = ?')->execute([$areaId]);
        $stmt = $db->prepare('INSERT INTO area_districts (district, area_id) VALUES (?, ?)');
        foreach ($districts as $district) {
            $stmt->execute([$district, $areaId]);
        }
    }
}
