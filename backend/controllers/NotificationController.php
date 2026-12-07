<?php
declare(strict_types=1);
require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../services/ProfileMutationService.php';

final class NotificationController
{
    public static function index(array $params = []): void
    {
        Auth::requireActiveAccount();
        Response::ok(NotificationModel::listing((int) Auth::userId(), ListQuery::page(),
            ListQuery::perPage(), ListQuery::flag('unread'), ListQuery::enum('type', ['job', 'bid', 'payment', 'complaint', 'delivery', 'message'])));
    }

    public static function markRead(array $params = []): void
    {
        Auth::requireActiveAccount();
        $in = Router::jsonBody();
        if (array_diff(array_keys($in), ['notification_id','all'])
            || (array_key_exists('all',$in) && !is_bool($in['all']))
            || (($in['all']??false) && array_key_exists('notification_id',$in)))
            Response::error('Select one notification or all.',422);
        $id=null;
        if (($in['all']??false)!==true) {
            $raw=$in['notification_id']??null;
            if ((!is_int($raw) && !is_string($raw)) || !preg_match('/\A[1-9][0-9]{0,9}\z/',$raw.'') || (float)$raw>2147483647)
                Response::error('Select a notification or all.',422);
            $id=(int)$raw;
        }
        try {
            $marked=ProfileMutationService::run((int)Auth::userId(),(string)Auth::role(),
                static fn(array $account)=>NotificationModel::markRead((int)Auth::userId(),$id));
        } catch (DomainException $e) { Response::error($e->getMessage(),$e->getCode()===403?403:409); }
        Response::ok(['marked'=>$marked]);
    }

    public static function unreadCount(array $params = []): void
    {
        Auth::requireActiveAccount();
        Response::ok(['count' => NotificationModel::unreadCount((int) Auth::userId())]);
    }
}
