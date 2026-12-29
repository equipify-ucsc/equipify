<?php
/**
 * SQL for the `notifications` table. Only place that reads/writes it.
 * Other modules never call this directly: they use NotificationService::notify().
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class NotificationModel
{
    /** @return int the new notification_id */
    public static function insert(int $userId, string $type, string $title, string $body, ?string $link): int
    {
        $db = getDbConnection();
        $stmt = $db->prepare(
            'INSERT INTO notifications (user_id, type, title, body, link)
             VALUES (:user_id, :type, :title, :body, :link)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':type'    => $type,
            ':title'   => $title,
            ':body'    => $body,
            ':link'    => $link,
        ]);
        return (int) $db->lastInsertId();
    }
}
