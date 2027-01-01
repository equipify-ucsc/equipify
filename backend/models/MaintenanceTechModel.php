<?php
/**
 * SQL for the `maintenance_techs` subtype table (1:0..1 on users.user_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class MaintenanceTechModel
{
    /**
     * Whose staff a query may see (schema/065): everybody in the manager's area,
     * and the ones they registered who are not in an area yet.
     */
    private const OF_MANAGER =
        'JOIN area_managers am ON am.user_id = ?
                              AND (mt.area_id = am.area_id OR (mt.area_id IS NULL AND mt.registered_by = am.user_id))';

    /**
     * Inserts the subtype row, in the area of the manager who registers them. Does
     * not manage a transaction: the caller (a service) wraps this with the `users`
     * insert.
     *
     * @param array{specialization:string,years_experience:?int} $t
     */
    public static function insert(int $userId, int $registeredBy, array $t): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO maintenance_techs
                 (user_id, registered_by, area_id, specialization, years_experience)
             VALUES (:user_id, :registered_by, (SELECT area_id FROM area_managers WHERE user_id = :manager_id),
                     :specialization, :years_experience)'
        );
        $stmt->execute([
            ':user_id'          => $userId,
            ':registered_by'    => $registeredBy,
            ':manager_id'       => $registeredBy,
            ':specialization'   => $t['specialization'],
            ':years_experience' => $t['years_experience'],
        ]);
    }

    /**
     * Records which equipment categories the technician services. Does not
     * manage a transaction: the registration service wraps it.
     *
     * @param int[] $categoryIds
     */
    public static function insertCategories(int $userId, array $categoryIds): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO maintenance_tech_categories (user_id, category_id)
             VALUES (:user_id, :category_id)'
        );
        foreach ($categoryIds as $categoryId) {
            $stmt->execute([':user_id' => $userId, ':category_id' => $categoryId]);
        }
    }

    /**
     * The roster of one area manager: an area manager never sees another area's
     * technicians.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function allForManager(int $areaManagerId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.district,
                    mt.specialization, mt.years_experience, mt.availability_status,
                    u.account_status, u.created_at
               FROM maintenance_techs mt
               ' . self::OF_MANAGER . '
               JOIN users u ON u.user_id = mt.user_id
              ORDER BY u.created_at DESC'
        );
        $stmt->execute([$areaManagerId]);
        return $stmt->fetchAll();
    }

    /**
     * One technician of that roster, with their area and who registered them. The
     * `users` part comes from UserModel::findAccount.
     *
     * @return array<string,mixed>|null
     */
    public static function findForManager(int $userId, int $areaManagerId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT mt.bio, mt.years_experience, mt.availability_status,
                    a.name AS area_name, r.full_name AS registered_by_name
               FROM maintenance_techs mt
               ' . self::OF_MANAGER . '
               JOIN users r      ON r.user_id = mt.registered_by
               LEFT JOIN areas a ON a.area_id = mt.area_id
              WHERE mt.user_id = ?'
        );
        $stmt->execute([$areaManagerId, $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** The equipment categories the technician services. @return string[] */
    public static function categoryNames(int $userId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT c.name
               FROM maintenance_tech_categories tc
               JOIN equipment_categories c ON c.category_id = tc.category_id
              WHERE tc.user_id = ?
              ORDER BY c.name'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Puts the technicians this manager registered before they had an area into this one. */
    public static function placeInArea(int $areaManagerId, int $areaId): void
    {
        getDbConnection()->prepare('UPDATE maintenance_techs SET area_id = ? WHERE registered_by = ? AND area_id IS NULL')
            ->execute([$areaId, $areaManagerId]);
    }

    public static function setAvailability(int $userId, string $status): void
    {
        getDbConnection()->prepare('UPDATE maintenance_techs SET availability_status = ? WHERE user_id = ?')
            ->execute([$status, $userId]);
    }

    /** The subtype row for a profile page (the `users` part comes from UserModel::findAccount). */
    public static function findDetails(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT bio, years_experience, specialization, availability_status
               FROM maintenance_techs WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param array{bio:?string,years_experience:?int,specialization:?string} $t */
    public static function updateDetails(int $userId, array $t): void
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE maintenance_techs
                SET bio = :bio, years_experience = :years_experience, specialization = :specialization
              WHERE user_id = :id'
        );
        $stmt->execute([
            ':bio'              => $t['bio'],
            ':years_experience' => $t['years_experience'],
            ':specialization'   => $t['specialization'],
            ':id'               => $userId,
        ]);
    }
}
