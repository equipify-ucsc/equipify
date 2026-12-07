<?php
/** Standalone synthetic logistics only. No rentals, returns, payments or external messages. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../tests/week4_fixture.php';
require __DIR__.'/../models/DeliveryModel.php';
week4Safety();
$metadata=__DIR__.'/../../tmp/'.(in_array('--week7',$argv,true)?'week7-fixture.json':'week6-fixture.json');
$server=new PDO('mysql:host=127.0.0.1;port=13307',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$datadir=realpath($server->query('SELECT @@datadir')->fetchColumn());
$tmp=realpath(__DIR__.'/../../tmp');
if (!$datadir || !$tmp || !str_starts_with(strtolower($datadir),strtolower($tmp.DIRECTORY_SEPARATOR))) throw new RuntimeException('Workspace-owned isolated database required.');
if (!in_array('--fresh',$argv,true) && is_file($metadata)) {
    $prior=json_decode(file_get_contents($metadata),true,512,JSON_THROW_ON_ERROR);
    if (($prior['version']??null)===1 && preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$prior['database']??'') && realpath($prior['datadir'])===$datadir) {
        $q=$server->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name=\'deliveries\'');$q->execute([$prior['database']]);
        if ((int)$q->fetchColumn()===1) {echo "REUSED: existing synthetic Week 6 demo; login accounts preserved.\n";exit;}
    }
}
$f=week4Fixture();$db=getDbConnection();
$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week4_delivery_personnel_assignment.sql'));
$m=$f['ids']['area_manager'];$p=$f['ids']['delivery_personnel'];$v=$f['vehicles']['first'];
$zone=new DateTimeZone('Asia/Colombo');$now=new DateTimeImmutable('now',$zone);
$start=$now->modify('+1 day')->format('Y-m-d\TH:i');$end=$now->modify('+1 day +1 hour')->format('Y-m-d\TH:i');
$f['completed']=[];$f['cancelled']=[];$f['pending']=[];$f['assigned']=[];$f['foreign']=[];
function labelDelivery(PDO $db,int $id,string $label):void {$db->prepare('UPDATE deliveries SET related_reference=? WHERE delivery_id=?')->execute([$label,$id]);}
for($i=0;$i<12;$i++) {
    $id=week4Delivery($m);labelDelivery($db,$id,'SYNTHETIC-HISTORY-'.str_pad((string)$i,2,'0',STR_PAD_LEFT));
    DeliveryModel::assignPersonnel($m,$id,$p,$start,$end,0,$v);
    $db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$now->modify('-30 minutes')->format('Y-m-d H:i:s'),$now->modify('+30 minutes')->format('Y-m-d H:i:s'),$id]);
    DeliveryModel::transition($m,$id,1,'in_transit');DeliveryModel::transition($m,$id,2,'delivered');$f['completed'][]=$id;
}
for($i=0;$i<4;$i++) {$id=week4Delivery($m);labelDelivery($db,$id,'SYNTHETIC-CANCELLED-'.$i);DeliveryModel::cancel($m,$id,0,'Synthetic demo cancellation');$f['cancelled'][]=$id;}
for($i=0;$i<18;$i++) {$id=week4Delivery($m);labelDelivery($db,$id,'SYNTHETIC-PENDING-'.str_pad((string)$i,2,'0',STR_PAD_LEFT));$f['pending'][]=$id;}
labelDelivery($db,$f['pending'][17],'<img src=x onerror=window.W6_XSS=1> SYNTHETIC');
for($i=0;$i<3;$i++) {
    $id=week4Delivery($m);labelDelivery($db,$id,'SYNTHETIC-ASSIGNED-'.$i);
    $s=$now->modify('+'.(2+$i).' days')->format('Y-m-d\TH:i');$e=$now->modify('+'.(2+$i).' days +1 hour')->format('Y-m-d\TH:i');
    DeliveryModel::assignPersonnel($m,$id,$f['ids']['driver_two'],$s,$e,0,$f['vehicles']['peer']);$f['assigned'][]=$id;
}
$id=week4Delivery($m);labelDelivery($db,$id,'SYNTHETIC-IN-TRANSIT');DeliveryModel::assignPersonnel($m,$id,$p,$start,$end,0,$v);
$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$now->modify('-5 minutes')->format('Y-m-d H:i:s'),$now->modify('+55 minutes')->format('Y-m-d H:i:s'),$id]);
DeliveryModel::transition($m,$id,1,'in_transit');$f['in_transit']=$id;
for($i=0;$i<4;$i++){$id=week4Delivery($f['ids']['manager_foreign'],2);labelDelivery($db,$id,'FOREIGN-SECRET-'.$i);$f['foreign'][]=$id;}
// Real recipient-scoped service notifications from actual synthetic assignments;
// do not fabricate late/failed events or manager event coverage.
$db->prepare('UPDATE notifications SET is_read=1,read_at=NOW() WHERE user_id=? AND MOD(notification_id,2)=0')->execute([$p]);
$f+=['version'=>1,'datadir'=>$datadir,'http_port'=>18106,'created_at'=>$now->format(DateTimeInterface::ATOM),
    'blocked'=>['return_requests','delivery_type','equipment_reference','late_alerts','failed_alerts'],'date'=>$now->format('Y-m-d')];
file_put_contents($metadata,json_encode($f,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo 'READY: standalone synthetic logistics database '.$f['database']."; no rental/return records fabricated.\n";
