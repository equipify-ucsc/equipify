<?php
declare(strict_types=1);
require __DIR__.'/../models/NotificationModel.php';
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week7-test-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))exit(2);
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))exit(2);
$checks=0;function check(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('Race persistence mismatch');$checks++;}
$s=$db->prepare('SELECT availability_status FROM delivery_personnel WHERE user_id=?');$s->execute([$f['ids']['driver_two']]);check($s->fetchColumn()==='unavailable');
$s->execute([$f['ids']['delivery_personnel']]);$availability=$s->fetchColumn();$s=$db->prepare('SELECT status,delivery_personnel_id FROM deliveries WHERE delivery_id=?');$s->execute([$f['race_delivery']]);$delivery=$s->fetch();
check(($availability==='unavailable' && $delivery['delivery_personnel_id']===null) || ($availability==='available' && (int)$delivery['delivery_personnel_id']===$f['ids']['delivery_personnel']));
$p=NotificationModel::messagePreference($f['ids']['customer']);check($p['enabled']&&$p['version']===2);
$s=$db->prepare('SELECT message_id FROM messages WHERE request_key=?');$s->execute([str_repeat('e',64)]);$id=$s->fetchColumn();check($id!==false);
$s=$db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND event_key=?');$s->execute([$f['ids']['customer'],'message:'.$id.':sent']);check((int)$s->fetchColumn()<=1);
echo "PASS: $checks persisted availability/assignment/preference/message race checks.\n";
