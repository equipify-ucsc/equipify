<?php
/** Dedicated legacy fixture; never remove event identities from the main test fixture. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';$f=week4Fixture(false);$db=getDbConnection();
require __DIR__.'/../models/ComplaintModel.php';
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function pending():void{global $f,$db;$before=(int)$db->query('SELECT COUNT(*) FROM complaints')->fetchColumn();try{ComplaintModel::insert($f['ids']['customer'],'customer',$f['ids']['renting_party'],['category'=>'Other','subject'=>'Pending schema','description'=>'Synthetic'],null);}catch(DomainException $e){check($e->getCode()===409,'Missing/partial event support fails closed');check((int)$db->query('SELECT COUNT(*) FROM complaints')->fetchColumn()===$before,'No partial complaint');return;}throw new RuntimeException('Expected pending schema rejection');}
foreach(['Read legacy','Unread legacy'] as $title){$n=NotificationService::notify($f['ids']['customer'],'complaint',$title,'Historical synthetic notice');if($title==='Read legacy')NotificationModel::markRead($f['ids']['customer'],$n['notification_id']);}
$before=$db->query('SELECT * FROM notifications ORDER BY notification_id')->fetchAll();
check(!NotificationModel::eventKeysSupported(),'Legacy schema');pending();
$db->exec('ALTER TABLE notifications ADD event_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL');check(!NotificationModel::eventKeysSupported(),'Partial schema without unique index');pending();
$db->exec('ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_user_event(user_id,event_key)');check(NotificationModel::eventKeysSupported(),'Completed legacy upgrade');
$after=$db->query('SELECT * FROM notifications ORDER BY notification_id')->fetchAll();check(count($after)===count($before),'No lost legacy notices');foreach($before as $i=>$row){foreach($row as $key=>$value)check($after[$i][$key]===$value,'Preserved historical field '.$key);check($after[$i]['event_key']===null,'No invented legacy key');}
check((int)$after[0]['is_read']===1&&$after[0]['read_at']!==null&&(int)$after[1]['is_read']===0&&$after[1]['read_at']===null,'Read and unread history preserved');
$id=ComplaintModel::insert($f['ids']['customer'],'customer',$f['ids']['renting_party'],['category'=>'Other','subject'=>'Upgraded schema','description'=>'Synthetic'],null);check($id>0,'Submission works after upgrade');
echo "PASS: $checks dedicated notification legacy/partial upgrade checks; TEST_DATABASE=".$f['database']."\n";
