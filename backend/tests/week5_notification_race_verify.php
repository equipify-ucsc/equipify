<?php
declare(strict_types=1);
require __DIR__.'/week4_fixture.php';week4Safety();$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic required');putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
$adminIds=array_map('intval',$db->query("SELECT user_id FROM users WHERE role='admin' AND account_status='active' ORDER BY user_id")->fetchAll(PDO::FETCH_COLUMN));$id=$f['notification_races'][0];
foreach(['status'=>[$f['ids']['customer']],'escalation'=>$adminIds] as $kind=>$expected){$s=$db->prepare('SELECT user_id FROM notifications WHERE event_key=? ORDER BY user_id');$s->execute(['complaint:'.$id.':version:1:'.$kind]);if(array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN))!==$expected)throw new RuntimeException('Wrong duplicate/concurrent recipients');}
$id=$f['notification_races'][1];$s=$db->prepare('SELECT user_id FROM notifications WHERE event_key=? ORDER BY user_id');$s->execute(['complaint:'.$id.':submitted']);if(array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN))!==$adminIds)throw new RuntimeException('Replay duplication');
echo "PASS: 3 concurrent notification recipient/deduplication checks\n";
