<?php
declare(strict_types=1);
require_once __DIR__.'/../models/AnalyticsModel.php';
final class AdminDashboardController
{
    public static function index(array $params=[]):void
    {
        Auth::requireRole(['admin']);
        Auth::requireActiveAccount();
        try {
            $data=AnalyticsModel::admin((int)Auth::userId(),$_GET);
        } catch(DomainException $e) { Response::error($e->getMessage(),$e->getCode()); }
        Response::ok($data);
    }
}
