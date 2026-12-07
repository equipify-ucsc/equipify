<?php
/** Adds real synthetic deadline occurrences only to the owned localhost fixture. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../tests/week4_fixture.php';
require __DIR__.'/../models/DeliveryModel.php';
week4Safety();
$path=__DIR__.'/../../tmp/week6-fixture.json';
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents($path)),true,512,JSON_THROW_ON_ERROR);
$tmp=realpath(__DIR__.'/../../tmp');$dir=realpath($f['datadir']??'');
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']??'') || !$dir || !$tmp || !str_starts_with(strtolower($dir),strtolower($tmp.DIRECTORY_SEPARATOR)))throw new RuntimeException('Owned fixture required.');
putenv('EQUIPIFY_DB_NAME='.$f['database']);
$db=getDbConnection();$identity=$db->query('SELECT DATABASE(),@@port,@@datadir')->fetch(PDO::FETCH_NUM);
if($identity[0]!==$f['database'] || (int)$identity[1]!==13307 || realpath($identity[2])!==$dir)throw new RuntimeException('Wrong isolated database.');
if(!DeliveryLateAlertService::supported()){echo "BLOCKED: late-demo mappings/deduplication contract unavailable; existing logistics demo retained.\n";exit;}
if(!empty($f['late_demo'])){echo "REUSED: synthetic late scenarios preserved.\n";exit;}
$now=DeliveryLateAlertService::databaseNow();$m=$f['ids']['area_manager'];
// Synthetic scheduling is explicit; no rental/return/failure lifecycle is invented.
foreach(['late'=>-45,'within_grace'=>-10,'future'=>60] as $label=>$offset){
    $id=week4Delivery($m);
    $end=$now->modify(($offset>=0?'+':'').$offset.' minutes');
    $db->prepare('UPDATE deliveries SET related_reference=?,scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([
        'SYNTHETIC-DEADLINE-'.strtoupper($label),$end->modify('-1 hour')->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$id]);
    $f['late_demo'][$label]=$id;
}
$f['blocked']=array_values(array_diff($f['blocked']??[],['late_alerts']));
file_put_contents($path,json_encode($f,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "READY: synthetic overdue, grace-window and future-deadline records; worker creates actual database notices.\n";
