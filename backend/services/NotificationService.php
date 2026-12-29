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
 * For now it stores the row in the user's feed. Email is added inside this
 * class in Week 3, so callers do not change.
 *
 * Call it inside the transaction of the change it reports. The two are then
 * saved or rolled back together, and nobody is told about something that did
 * not happen. (That is also why the Week 3 email has to be sent after the
 * commit, not from in here directly.)
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/NotificationModel.php';

final class NotificationService
{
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

        return NotificationModel::insert($userId, $type, $title, $body, $link);
    }

    private static function check(string $value, int $max, string $name): void
    {
        if (trim($value) === '' || mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException("Notification {$name} must be 1 to {$max} characters.");
        }
    }
}
