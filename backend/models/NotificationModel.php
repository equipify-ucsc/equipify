<?php
/**
 * SQL for the `notifications` table. Only place that reads/writes it.
 * Other modules never call this directly: they use NotificationService::notify().
 *
 * Every read and write is for one user_id, so a guessed notification_id never
 * reaches somebody else's feed.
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

    /** Whether it was really saved, for the email sent after the transaction. */
    public static function exists(int $notificationId): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM notifications WHERE notification_id = :id');
        $stmt->execute([':id' => $notificationId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param string $type '' = every type
     * @return array<int,array<string,mixed>> newest first
     */
    public static function pageForUser(int $userId, string $type, bool $unreadOnly, int $limit, int $offset): array
    {
        [$where, $bind] = self::filter($userId, $type, $unreadOnly);
        $stmt = getDbConnection()->prepare(
            'SELECT notification_id, type, title, body, link, is_read, created_at
               FROM notifications WHERE ' . $where . '
              ORDER BY created_at DESC, notification_id DESC
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    public static function countForUser(int $userId, string $type = '', bool $unreadOnly = false): int
    {
        [$where, $bind] = self::filter($userId, $type, $unreadOnly);
        $stmt = getDbConnection()->prepare('SELECT COUNT(*) FROM notifications WHERE ' . $where);
        $stmt->execute($bind);
        return (int) $stmt->fetchColumn();
    }

    public static function belongsTo(int $notificationId, int $userId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM notifications WHERE notification_id = :id AND user_id = :user_id'
        );
        $stmt->execute([':id' => $notificationId, ':user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param int|null $notificationId null = all of them
     * @return int how many were unread until now
     */
    public static function markRead(int $userId, ?int $notificationId): int
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE notifications SET is_read = 1, read_at = NOW()
              WHERE user_id = ? AND is_read = 0' . ($notificationId === null ? '' : ' AND notification_id = ?')
        );
        $stmt->execute($notificationId === null ? [$userId] : [$userId, $notificationId]);
        return $stmt->rowCount();
    }

    /** @return array{0:string,1:array<int,int|string>} the WHERE clause and its values */
    private static function filter(int $userId, string $type, bool $unreadOnly): array
    {
        $where = 'user_id = ?';
        $bind  = [$userId];
        if ($type !== '') {
            $where .= ' AND type = ?';
            $bind[] = $type;
        }
        if ($unreadOnly) {
            $where .= ' AND is_read = 0';
        }
        return [$where, $bind];
    }
}
