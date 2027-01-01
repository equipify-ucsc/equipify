<?php
/**
 * SQL for the `wishlists` table: the listings a customer has saved.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class WishlistModel
{
    /**
     * Saved listings, newest first. A listing customers may no longer see is
     * still returned, with is_public = 0, so the page can show it as
     * unavailable instead of silently dropping it.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function allForCustomer(int $customerId): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT e.equipment_id, e.title, e.daily_rate_lkr, e.district, e.status,
                    t.name AS type_name, c.icon AS category_icon, rp.business_name,
                    (e.status <> 'retired' AND t.is_active = 1 AND c.is_active = 1) AS is_public,
                    (SELECT p.photo_id FROM equipment_photos p
                      WHERE p.equipment_id = e.equipment_id
                      ORDER BY p.is_cover DESC, p.sort_order, p.photo_id
                      LIMIT 1) AS cover_photo_id,
                    w.created_at AS saved_at
               FROM wishlists w
               JOIN equipment e            ON e.equipment_id = w.equipment_id
               JOIN equipment_types t      ON t.type_id = e.type_id
               JOIN equipment_categories c ON c.category_id = t.category_id
               JOIN renting_parties rp     ON rp.user_id = e.owner_id
              WHERE w.customer_id = :customer_id
              ORDER BY w.created_at DESC, w.equipment_id DESC"
        );
        $stmt->execute([':customer_id' => $customerId]);
        return $stmt->fetchAll();
    }

    /** @return int[] the saved equipment ids */
    public static function idsForCustomer(int $customerId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT equipment_id FROM wishlists WHERE customer_id = :customer_id ORDER BY equipment_id'
        );
        $stmt->execute([':customer_id' => $customerId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function countForCustomer(int $customerId): int
    {
        $stmt = getDbConnection()->prepare('SELECT COUNT(*) FROM wishlists WHERE customer_id = ?');
        $stmt->execute([$customerId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return bool false when it was already saved: the composite key keeps one row */
    public static function insert(int $customerId, int $equipmentId): bool
    {
        $stmt = getDbConnection()->prepare(
            'INSERT IGNORE INTO wishlists (customer_id, equipment_id) VALUES (:customer_id, :equipment_id)'
        );
        $stmt->execute([':customer_id' => $customerId, ':equipment_id' => $equipmentId]);
        return $stmt->rowCount() === 1;
    }

    public static function delete(int $customerId, int $equipmentId): void
    {
        $stmt = getDbConnection()->prepare(
            'DELETE FROM wishlists WHERE customer_id = :customer_id AND equipment_id = :equipment_id'
        );
        $stmt->execute([':customer_id' => $customerId, ':equipment_id' => $equipmentId]);
    }
}
