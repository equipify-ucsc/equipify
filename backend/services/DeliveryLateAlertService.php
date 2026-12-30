<?php
/** Real deadline checks, independent of dashboard traffic; no delivery state mutations. */
declare(strict_types=1);
require_once __DIR__.'/DeliveryAlertPolicy.php';
require_once __DIR__.'/NotificationService.php';

final class DeliveryLateAlertService
{
    public static function supported(): bool
    {
        if(!DeliveryAlertPolicy::mappingsApproved() || !NotificationModel::eventKeysSupported())return false;
        return count(getDbConnection()->query("SHOW COLUMNS FROM deliveries WHERE Field IN ('scheduled_at','scheduled_end_at','assigned_by','area_id')")->fetchAll())===4;
    }

    public static function databaseNow(): DateTimeImmutable
    {
        // getDbConnection pins the SQL session to UTC+05:30.
        return new DateTimeImmutable(getDbConnection()->query('SELECT CURRENT_TIMESTAMP')->fetchColumn(),new DateTimeZone('Asia/Colombo'));
    }

    /** Caller-supplied clocks are used only by isolated tests, not by HTTP/CLI input. */
    public static function check(int $deliveryId,?DateTimeImmutable $now=null): array
    {
        if($deliveryId<1)throw new InvalidArgumentException('A valid delivery ID is required.');
        if(!self::supported())return ['status'=>'unavailable'];
        $db = getDbConnection();
        $nested = $db->inTransaction();
        for ($attempt = 1; ; $attempt++) {
            try {
                return self::checkOnce($db, $deliveryId, $now);
            } catch (PDOException $e) {
                // MariaDB can report 1020 after a competing checker commits.
                // Retry the whole transaction with a fresh snapshot, never a caller's transaction.
                $errno = (int)($e->errorInfo[1] ?? 0);
                if ($nested || $attempt >= 3 || !in_array($errno, [1020,1213], true)) throw $e;
                usleep(10000 * $attempt);
            }
        }
    }

    private static function checkOnce(PDO $db, int $deliveryId, ?DateTimeImmutable $now): array
    {
        $owns=!$db->inTransaction();
        if($owns)$db->beginTransaction();else $db->exec('SAVEPOINT delivery_late_alert');
        try{
            $probe=$db->prepare('SELECT area_id,assigned_by FROM deliveries WHERE delivery_id=?');$probe->execute([$deliveryId]);$identity=$probe->fetch();
            $result=['status'=>'not_found'];
            if($identity){
                // Same area-first ordering as assignments, completion and cancellation.
                $area=$db->prepare('SELECT area_id FROM areas WHERE area_id=? AND is_active=1 FOR UPDATE');$area->execute([$identity['area_id']]);
                $activeArea=(bool)$area->fetchColumn();
                $actor=$db->prepare('SELECT role,account_status FROM users WHERE user_id=? FOR UPDATE');$actor->execute([$identity['assigned_by']]);$user=$actor->fetch();
                $manager=$db->prepare('SELECT area_id FROM area_managers WHERE user_id=? FOR UPDATE');$manager->execute([$identity['assigned_by']]);$managerArea=$manager->fetchColumn();
                $lock=$db->prepare('SELECT * FROM deliveries WHERE delivery_id=? FOR UPDATE');$lock->execute([$deliveryId]);$delivery=$lock->fetch();
                $result=['status'=>'recipient_unavailable'];
                if($delivery && (int)$delivery['area_id']===(int)$identity['area_id'] && (int)$delivery['assigned_by']===(int)$identity['assigned_by']
                    && $activeArea && $user && $user['role']==='area_manager' && $user['account_status']==='active' && (int)$managerArea===(int)$delivery['area_id']){
                    $state=DeliveryAlertPolicy::forRecord($delivery,$now??self::databaseNow());
                    $result=['status'=>$state['completion_deadline']===null?'deadline_unavailable':'not_late'];
                    if($state['is_late']){
                        $key=DeliveryAlertPolicy::eventKey($deliveryId,$state['completion_deadline']);
                        // A locking/current read plus the delivery lock deduplicates
                        // globally for the occurrence, including recipient changes.
                        $existing=$db->prepare('SELECT notification_id FROM notifications WHERE event_key=? LIMIT 1 FOR UPDATE');$existing->execute([$key]);
                        $id=$existing->fetchColumn();
                        if($id!==false)$result=['status'=>'duplicate','notification_id'=>(int)$id];
                        else{
                            $notice=NotificationService::notify((int)$delivery['assigned_by'],'delivery','Delivery late',
                                'Delivery #'.$deliveryId.' remains '.$delivery['status'].'. Completion deadline: '.$state['completion_deadline'].' (Asia/Colombo); grace: '.$state['grace_minutes'].' minutes.',
                                '/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=active&q='.$deliveryId,$key);
                            $result=['status'=>'created','notification_id'=>$notice['notification_id']];
                        }
                    }
                }
            }
            if($owns)$db->commit();else $db->exec('RELEASE SAVEPOINT delivery_late_alert');
            return $result;
        }catch(Throwable $e){
            if($db->inTransaction()){if($owns)$db->rollBack();else{$db->exec('ROLLBACK TO SAVEPOINT delivery_late_alert');$db->exec('RELEASE SAVEPOINT delivery_late_alert');}}
            throw $e;
        }
    }

    /** Finite keyset sweep. Previously notified low IDs cannot starve later rows. */
    public static function sweep(): array
    {
        if(!self::supported())return ['available'=>false,'checked'=>0,'created'=>0];
        $db=getDbConnection();$now=self::databaseNow();$cutoff=$now->modify('-'.DeliveryAlertPolicy::graceMinutes().' minutes')->format('Y-m-d H:i:s');
        $upper=(int)$db->query('SELECT COALESCE(MAX(delivery_id),0) FROM deliveries')->fetchColumn();$cursor=0;
        $summary=['available'=>true,'checked'=>0,'created'=>0,'duplicate'=>0,'skipped'=>0];
        do{
            $query=$db->prepare("SELECT delivery_id FROM deliveries WHERE delivery_id>? AND delivery_id<=? AND status IN ('pending','assigned','in_transit') AND scheduled_end_at IS NOT NULL AND scheduled_end_at<=? ORDER BY delivery_id LIMIT 100");
            $query->execute([$cursor,$upper,$cutoff]);$ids=$query->fetchAll(PDO::FETCH_COLUMN);
            foreach($ids as $id){$cursor=(int)$id;$result=self::check($cursor);$summary['checked']++;$bucket=in_array($result['status'],['created','duplicate'],true)?$result['status']:'skipped';$summary[$bucket]++;}
        }while(count($ids)===100);
        return $summary;
    }
}
