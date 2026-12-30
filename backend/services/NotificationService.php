<?php
/** Creates database-backed notifications for application workflows. */

declare(strict_types=1);

require_once __DIR__ . '/../models/NotificationModel.php';

final class NotificationService
{
    /** MessageModel already locks all participant user rows in numeric order. */
    public static function messageSent(int $recipient, string $path, int $messageId, int $conversationId): void
    {
        self::requireEventTransaction();
        $preference=NotificationModel::messagePreference($recipient,true);
        if($preference['supported'] && !$preference['enabled'])return;
        self::notify($recipient,'message','New message','You have a new message in a conversation.',
            $path.'?conversation_id='.$conversationId,'message:'.$messageId.':sent');
    }

    /**
     * @return array<string,mixed> The persisted notification row.
     * @throws InvalidArgumentException when the recipient or content is invalid.
     * @throws RuntimeException when the database cannot save the notification.
     */
    public static function notify(
        int $userId,
        string $type,
        string $title,
        string $body,
        ?string $link = null,
        ?string $eventKey = null
    ): array {
        if ($eventKey !== null) {
            if (!preg_match('/\A[a-z0-9:._-]{1,120}\z/D', $eventKey)) throw new InvalidArgumentException('Invalid notification event key.');
            if (!NotificationModel::eventKeysSupported()) throw new DomainException('Notification event migration is pending or incomplete.', 409);
        }
        $type = trim($type);
        $title = trim($title);
        $body = trim($body);
        $link = $link === null ? null : trim($link);

        if ($userId < 1) {
            throw new InvalidArgumentException('A valid recipient user ID is required.');
        }
        if ($type === '' || self::length($type) > 80) {
            throw new InvalidArgumentException('A valid notification type is required.');
        }
        if ($title === '' || self::length($title) > 150) {
            throw new InvalidArgumentException('A valid notification title is required.');
        }
        if ($body === '' || strlen($body) > 65535) {
            throw new InvalidArgumentException('A valid notification body is required.');
        }
        if ($link === '') {
            $link = null;
        }
        if ($link !== null && self::length($link) > 500) {
            throw new InvalidArgumentException('The notification link is too long.');
        }
        if ($link !== null && (!preg_match('#\A/(?!/)#', $link)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $link)
            || preg_match('/[\x00-\x1f\x7f\\\\]/', rawurldecode($link))
            || strpos(rawurldecode($link), '//') === 0)) {
            throw new InvalidArgumentException('Notification links must be local absolute paths.');
        }

        try {
            if (!NotificationModel::userExists($userId)) {
                throw new InvalidArgumentException('The notification recipient does not exist.');
            }

            return NotificationModel::insert([
                'user_id' => $userId,
                'type'    => $type,
                'title'   => $title,
                'body'    => $body,
                'link'    => $link,
                'event_key' => $eventKey,
            ]);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0),[1020,1205,1213],true)) throw $e;
            error_log('Notification persistence failed.');
            throw new RuntimeException('Notification could not be saved.');
        }
    }

    private static function requireEventTransaction(): void
    {
        if (!getDbConnection()->inTransaction()) throw new LogicException('Workflow notifications require the source transaction.');
        if (!NotificationModel::eventKeysSupported()) throw new DomainException('Notification event migration is pending or incomplete.', 409);
    }

    private static function adminComplaintAlert(int $id, string $event, string $title, string $body): void
    {
        // Current locking read: revoked/inactive roles cannot be selected from an old snapshot.
        $recipients = getDbConnection()->query("SELECT user_id FROM users WHERE role='admin' AND account_status='active' ORDER BY user_id LOCK IN SHARE MODE")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($recipients as $recipient) self::notify((int)$recipient, 'complaint', $title, $body,
            '/frontend/Admin/Complaints%20%26%20Users/index.html', $event);
    }

    public static function complaintSubmitted(int $id): void
    {
        self::requireEventTransaction();
        self::adminComplaintAlert($id, 'complaint:'.$id.':submitted', 'New complaint', 'Complaint #'.$id.' was submitted for Admin review.');
    }

    public static function complaintWorkflow(array $complaint, int $newVersion, string $status): void
    {
        self::requireEventTransaction();
        $labels = ['under_review'=>'Under Review','resolved'=>'Resolved','dismissed'=>'Dismissed','escalated'=>'Escalated'];
        if (!isset($labels[$status])) throw new InvalidArgumentException('Invalid complaint notification status.');
        $id=(int)$complaint['complaint_id'];
        $paths=['customer'=>'Customer','renting_party'=>'Renting%20Party','freelance_worker'=>'Freelance%20Worker','maintenance_tech'=>'Technician','delivery_personnel'=>'Delivery%20Personnel'];
        $recipient=getDbConnection()->prepare('SELECT role FROM users WHERE user_id=? LOCK IN SHARE MODE');
        $recipient->execute([(int)$complaint['complainant_id']]); $role=$recipient->fetchColumn();
        // An operational complainant later promoted to manager still has no verified area ownership.
        if ($role !== 'area_manager') {
            $path = $role === 'admin' ? '/frontend/Admin/Complaints%20%26%20Users/index.html' : (isset($paths[$role]) ? '/frontend/'.$paths[$role].'/Complaints/index.html' : null);
            if ($path === null) throw new LogicException('Unknown complainant notification route.');
            self::notify((int)$complaint['complainant_id'],'complaint','Complaint status updated','Complaint #'.$id.' is now '.$labels[$status].'.',
                $path,'complaint:'.$id.':version:'.$newVersion.':status');
        }
        if ($status === 'escalated') {
            $severity = in_array($complaint['severity'] ?? null,['low','medium','high','critical'],true) ? $complaint['severity'] : 'unclassified';
            $priority = in_array($complaint['priority'] ?? null,['P1','P2','P3','P4'],true) ? $complaint['priority'] : 'unclassified';
            self::adminComplaintAlert($id,'complaint:'.$id.':version:'.$newVersion.':escalation','Complaint escalated',
                'Complaint #'.$id.' is Escalated. Severity: '.$severity.'. Priority: '.$priority.'.');
        }
    }

    public static function accountSanction(int $sanctionId, int $targetId, string $status): void
    {
        self::requireEventTransaction();
        if (!in_array($status,['suspended','banned'],true)) throw new InvalidArgumentException('Invalid sanction notification status.');
        // Stored for the affected account only. No private reason/complaint association or inaccessible link.
        self::notify($targetId,'complaint','Account status updated','Your account is now '.$status.'. Please contact support.',null,'sanction:'.$sanctionId);
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
