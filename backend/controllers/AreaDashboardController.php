<?php
declare(strict_types=1);
require_once __DIR__.'/../models/AnalyticsModel.php';
final class AreaDashboardController
{
    public static function index(array $params=[]): void
    {
        Auth::requireRole(['area_manager']);
        Auth::requireActiveAccount();
        try { $data=AnalyticsModel::area((int)Auth::userId(),$_GET); }
        catch(DomainException $e) { Response::error($e->getMessage(),$e->getCode()); }
        Response::ok($data);
    }
}
