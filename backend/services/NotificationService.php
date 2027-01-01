<?php
/**
 * The one way any module tells a user that something happened:
 *
 *     NotificationService::notify(
 *         $customerId,
 *         'rental',
 *         'Request accepted',
 *         'RQ-000042 was accepted. Sign the agreement and pay by 30 Oct.',
 *         '../Rental History/index.html?rental=42'
 *     );
 *
 * It stores the row in the user's feed and emails them the same message.
 *
 * Call it inside the transaction of the change it reports. The two are then
 * saved or rolled back together, and nobody is told about something that did
 * not happen: the email goes out at the end of the request, and only if the row
 * is there by then.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app_config.php';
require_once __DIR__ . '/../core/Mailer.php';
require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/EmailTemplates.php';

final class NotificationService
{
    /** users.role => its folder in frontend/, for the links in emails. */
    private const ROLE_FOLDERS = [
        'customer'           => 'Customer',
        'renting_party'      => 'Renting Party',
        'freelance_worker'   => 'Freelance Worker',
        'maintenance_tech'   => 'Technician',
        'delivery_personnel' => 'Delivery Personnel',
        'area_manager'       => 'Area Manager',
        'admin'              => 'Admin',
    ];

    /**
     * @param string      $type  the feed's filter and icon, e.g. rental, payment,
     *                           assignment, complaint, message
     * @param string|null $link  a page of the reader's own role, written as the
     *                           Notifications page would link to it:
     *                           ../<Page>/index.html, with an optional ?query
     * @return int the new notification_id
     *
     * @throws InvalidArgumentException when the caller passes something the
     *         feed cannot show: a bug in the caller, not bad user input
     */
    public static function notify(int $userId, string $type, string $title, string $body, ?string $link = null): int
    {
        self::check($type, 80, 'type');
        self::check($title, 150, 'title');
        self::check($body, 2000, 'body');

        // The page puts this straight into an href, so it may only ever point
        // at one of our own pages: no scheme, no other host, no climbing out.
        if ($link !== null && (
            strlen($link) > 500
            || preg_match('#\A\.\./[A-Za-z0-9 &%_-]+/[A-Za-z0-9_-]+\.html(\?[^\x00-\x20\x7f\\\\<>"]*)?\z#', $link) !== 1
        )) {
            throw new InvalidArgumentException('Notification link must look like ../<Page>/index.html?query.');
        }

        $notificationId = NotificationModel::insert($userId, $type, $title, $body, $link);
        self::email($userId, $title, $body, $link, $notificationId);
        return $notificationId;
    }

    /** notify() for every active admin. */
    public static function notifyAdmins(string $type, string $title, string $body, ?string $link = null): void
    {
        foreach (UserModel::activeAdminIds() as $adminId) {
            self::notify($adminId, $type, $title, $body, $link);
        }
    }

    private static function email(int $userId, string $title, string $body, ?string $link, int $notificationId): void
    {
        $user = UserModel::findById($userId);
        if ($user === null || $user['account_status'] !== 'active') {
            return;
        }
        $url = $link === null ? null : self::absoluteUrl($link, (string) $user['role']);
        Mailer::send(
            (string) $user['email'],
            $title,
            EmailTemplates::notification((string) $user['full_name'], $body, $url),
            // Still inside a transaction means it was never committed.
            static fn (): bool => !getDbConnection()->inTransaction() && NotificationModel::exists($notificationId)
        );
    }

    /** '../Rental History/index.html?rental=42' as an address that works in an email. */
    private static function absoluteUrl(string $link, string $role): string
    {
        [$path, $query] = array_pad(explode('?', substr($link, 3), 2), 2, '');
        $path = self::ROLE_FOLDERS[$role] . '/' . $path;
        return appUrl() . '/frontend/' . implode('/', array_map('rawurlencode', explode('/', $path)))
            . ($query === '' ? '' : '?' . $query);
    }

    private static function check(string $value, int $max, string $name): void
    {
        if (trim($value) === '' || mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException("Notification {$name} must be 1 to {$max} characters.");
        }
    }
}
