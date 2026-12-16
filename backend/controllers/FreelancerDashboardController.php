<?php
/** Real job-offer/notification summary; unsupported settlement APIs fail closed. */
declare(strict_types=1);
require_once __DIR__.'/JobOfferController.php';
require_once __DIR__.'/../models/NotificationModel.php';

final class FreelancerDashboardController
{
    public static function dashboard(array $params=[]): void
    {
        Auth::requireRole(['freelance_worker']);
        Auth::requireActiveAccount();
        $jobs=JobOfferController::dashboardSummary((int)Auth::userId());
        $activity=[];
        foreach (NotificationModel::listing((int)Auth::userId(),1,50,false)['items'] as $notice) {
            $activity[]=['when'=>$notice['created_at'],'type'=>$notice['type'],
                'detail'=>$notice['title'].': '.$notice['body']];
        }
        Response::ok(['stats'=>['open_offers'=>$jobs['open_offers'],'active_jobs'=>null,
            'pending_bids'=>$jobs['pending_bids'],'month_earnings'=>null,
            'unread_notifications'=>NotificationModel::unreadCount((int)Auth::userId())],
            'earnings_chart'=>[],'recent_offers'=>$jobs['recent_offers'],
            'recent_activity'=>array_slice($activity,0,6)]);
    }

    public static function unavailable(array $params=[]): void
    {
        Auth::requireRole(['freelance_worker']);
        Auth::requireActiveAccount();
        Response::error('This feature is unavailable: persisted worker history, ratings and settlement records are not integrated.',409);
    }
}
