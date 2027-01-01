<?php
/**
 * The signed-in user's notification feed, for every role. Rows are written by
 * NotificationService::notify().
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../services/DeliveryService.php';
require_once __DIR__ . '/MessageController.php';

final class NotificationController
{
    /** GET /notifications?type=&unread=1&page=&per_page= */
    public static function index(array $params = []): void
    {
        $userId  = (int) Auth::userId();
        $type    = ListQuery::search('type');
        $unread  = ListQuery::flag('unread');
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();

        $rows = NotificationModel::pageForUser($userId, $type, $unread, $perPage, ($page - 1) * $perPage);
        Response::ok(ListQuery::envelope(
            array_map([self::class, 'present'], $rows),
            $page,
            $perPage,
            NotificationModel::countForUser($userId, $type, $unread)
        ));
    }

    /** PUT /notifications/read  {"notification_id": 3} for one, or {"all": true} */
    public static function markRead(array $params = []): void
    {
        $userId = (int) Auth::userId();
        $in     = Router::jsonBody();
        if (($in['all'] ?? null) === true) {
            Response::ok(['marked' => NotificationModel::markRead($userId, null)]);
        }

        $id = filter_var($in['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || !NotificationModel::belongsTo($id, $userId)) {
            Response::error('Notification not found.', 404);
        }
        Response::ok(['marked' => NotificationModel::markRead($userId, $id)]);
    }

    /**
     * GET /notifications/counts: the badges. "messages" is only there for the
     * roles whose messages come from this API; the other pages count their own
     * until messaging has its tables in use.
     *
     * Every open page asks for this twice a minute, so it is also where a late
     * delivery is noticed by the people who work on them.
     */
    public static function counts(array $params = []): void
    {
        if (in_array(Auth::role(), ['area_manager', 'delivery_personnel'], true)) {
            DeliveryService::alertLate();
        }
        $counts = ['notifications' => NotificationModel::countForUser((int) Auth::userId(), '', true)];
        if (in_array(Auth::role(), ['delivery_personnel', 'maintenance_tech'], true)) {
            $counts['messages'] = MessageController::unreadTotal();
        }
        Response::ok($counts);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        return [
            'notification_id' => (int) $row['notification_id'],
            'type'            => $row['type'],
            'title'           => $row['title'],
            'body'            => $row['body'],
            'link'            => $row['link'],
            'is_read'         => (bool) $row['is_read'],
            'created_at'      => $row['created_at'],
        ];
    }
}
