<?php
declare(strict_types=1);
require_once __DIR__.'/../models/CredentialDocModel.php';
final class AdminDashboardController
{
    public static function index(array $params=[]):void
    {
        Auth::requireRole(['admin']);
        Auth::requireActiveAccount();
        $db=getDbConnection();
        // A consistent read snapshot: unrelated requests cannot produce mixed totals.
        $db->beginTransaction();
        try {
            $users=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $open=(int)$db->query("SELECT COUNT(*) FROM complaints WHERE status='open'")->fetchColumn();
            $documents=CredentialDocModel::summary();
            $db->commit();
        } catch(Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
        Response::ok(['total_users'=>$users,'open_complaints'=>$open,'documents'=>$documents,
            'active_rentals'=>null,'rental_activity'=>null]);
    }
}
