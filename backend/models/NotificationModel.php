<?php
/** SQL access for persisted user notifications. */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class NotificationModel
{
    public static function preferencesSupported(): bool
    {
        $db=getDbConnection();
        $columns=$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notification_preferences'")->fetchAll(PDO::FETCH_COLUMN);
        $key=$db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notification_preferences' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
        return !array_diff(['user_id','category','channel','enabled','version','updated_at'],$columns) && $key===['user_id','category','channel'];
    }

    public static function messagePreference(int $userId, bool $lock=false): array
    {
        if(!self::preferencesSupported())return ['supported'=>false];
        $s=getDbConnection()->prepare("SELECT enabled,version FROM notification_preferences WHERE user_id=? AND category='message' AND channel='in_app'".($lock?' FOR UPDATE':''));
        $s->execute([$userId]);$row=$s->fetch();
        return ['supported'=>true,'category'=>'message','channel'=>'in_app','enabled'=>$row?(bool)$row['enabled']:true,
            'version'=>$row?(int)$row['version']:0,'source'=>$row?'saved':'default'];
    }

    /** Caller serializes on the current active user's row before preference rows. */
    public static function saveMessagePreference(int $userId, bool $enabled, int $version): array
    {
        $db=getDbConnection();if(!$db->inTransaction())throw new LogicException('Preference writes require the actor transaction.');
        $current=self::messagePreference($userId,true);
        if(!$current['supported'])throw new DomainException('Notification preference migration is not installed.',409);
        if($version!==$current['version'])throw new DomainException('Preferences changed. Refresh before saving.',409);
        if($current['source']==='saved' && $enabled===$current['enabled'])return $current;
        $s=$db->prepare("INSERT INTO notification_preferences(user_id,category,channel,enabled,version) VALUES(?,'message','in_app',?,1)
            ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),version=version+1");$s->execute([$userId,(int)$enabled]);
        return self::messagePreference($userId,true);
    }

    /** Legacy/imported rows do not gain permission to navigate off-site. */
    public static function safeLink(?string $link): ?string
    {
        if ($link===null || !preg_match('#\A/(?!/)#',$link)
            || preg_match('/[\x00-\x20\x7f\\\\]/',$link)
            || preg_match('/[\x00-\x1f\x7f\\\\]/',rawurldecode($link))
            || str_starts_with(rawurldecode($link),'//')) return null;
        return $link;
    }

    public static function eventKeysSupported(): bool
    {
        static $cached = null;
        if (PHP_SAPI !== 'cli' && $cached !== null) return $cached;
        $db = getDbConnection();
        $column = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND COLUMN_NAME='event_key'")->fetchColumn();
        $index = $db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND INDEX_NAME='uq_notifications_user_event' AND NON_UNIQUE=0 ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
        return $cached = (bool)$column && $index === ['user_id','event_key'];
    }

    private static function visibility(): string
    {
        if (!self::eventKeysSupported()) return '1=1';
        // New complaint events never become a side channel after a role change.
        $late="(event_key IS NULL OR (event_key NOT LIKE 'delivery:%:late:%' AND event_key NOT LIKE 'delivery:%:failed:manager'))";
        $tables=(int)getDbConnection()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('deliveries','area_managers','users','areas')")->fetchColumn();
        if($tables===4)$late="(event_key IS NULL OR (event_key NOT LIKE 'delivery:%:late:%' AND event_key NOT LIKE 'delivery:%:failed:manager') OR EXISTS (
                SELECT 1 FROM deliveries nd JOIN area_managers nm ON nm.user_id=notifications.user_id
                JOIN users nu ON nu.user_id=nm.user_id JOIN areas na ON na.area_id=nm.area_id
                WHERE nd.delivery_id=CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(notifications.event_key,':',2),':',-1) AS UNSIGNED)
                AND (nd.assigned_by=notifications.user_id OR notifications.event_key LIKE 'delivery:%:failed:manager')
                AND nd.area_id=nm.area_id
                AND na.is_active=1 AND nu.role='area_manager' AND nu.account_status='active'))";
        return "(event_key IS NULL OR event_key NOT LIKE 'complaint:%' OR EXISTS (SELECT 1 FROM users nr WHERE nr.user_id=notifications.user_id AND nr.role<>'area_manager' AND ((event_key NOT LIKE 'complaint:%:submitted' AND event_key NOT LIKE 'complaint:%:escalation') OR (nr.role='admin' AND nr.account_status='active')))) AND ".$late;
    }

    public static function unreadCount(int $userId): int
    {
        $stmt = getDbConnection()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND ' . self::visibility());
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function listing(int $userId, int $page, int $perPage, bool $unread, string $type = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $where = self::visibility() . ' AND user_id = ?' . ($unread ? ' AND is_read = 0' : '');
        $args = [$userId];
        if ($type !== '') { $where .= ' AND type = ?'; $args[] = $type; }
        $db = getDbConnection();
        $count = $db->prepare('SELECT COUNT(*) FROM notifications WHERE ' . $where);
        $count->execute($args);
        $total = (int) $count->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / $perPage))));
        $stmt = $db->prepare('SELECT notification_id, type, title, body, link, is_read, created_at, read_at
            FROM notifications WHERE ' . $where . ' ORDER BY created_at DESC, notification_id DESC LIMIT '
            . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $stmt->execute($args);
        return ['items' => array_map(static function(array $row):array {
            $row['link']=self::safeLink($row['link']); return $row;
        },$stmt->fetchAll()), 'page' => $page, 'per_page' => $perPage,
            'total' => $total, 'total_pages' => (int) ceil($total / $perPage)];
    }

    public static function markRead(int $userId, ?int $id): int
    {
        $stmt = getDbConnection()->prepare('UPDATE notifications SET is_read = 1, read_at = CURRENT_TIMESTAMP
            WHERE user_id = ? AND is_read = 0 AND ' . self::visibility() . ($id === null ? '' : ' AND notification_id = ?'));
        $stmt->execute($id === null ? [$userId] : [$userId, $id]);
        return $stmt->rowCount();
    }

    public static function userExists(int $userId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM users WHERE user_id = :user_id LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array{user_id:int,type:string,title:string,body:string,link:?string} $notification
     *  @return array<string,mixed>
     */
    public static function insert(array $notification): array
    {
        $db = getDbConnection();
        $eventKey = $notification['event_key'] ?? null;
        $stmt = $db->prepare('INSERT INTO notifications (user_id,type,title,body,link' . ($eventKey === null ? '' : ',event_key') . ') VALUES (?,?,?,?,?' . ($eventKey === null ? '' : ',?') . ')' . ($eventKey === null ? '' : ' ON DUPLICATE KEY UPDATE notification_id=LAST_INSERT_ID(notification_id)'));
        $values = [$notification['user_id'],$notification['type'],$notification['title'],$notification['body'],$notification['link']];
        if ($eventKey !== null) $values[] = $eventKey;
        $stmt->execute($values);

        $id = (int) $db->lastInsertId();
        $read = $db->prepare(
            'SELECT notification_id, user_id, type, title, body, link,
                    is_read, created_at, read_at
               FROM notifications WHERE notification_id = :id LIMIT 1'
        );
        $read->execute([':id' => $id]);
        $row = $read->fetch();
        if ($row === false) {
            throw new RuntimeException('Created notification could not be read back.');
        }

        $row['notification_id'] = (int) $row['notification_id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['is_read'] = (bool) $row['is_read'];
        return $row;
    }
}
