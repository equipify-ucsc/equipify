<?php
/** Fresh disposable fixture; real service/database, no application DB or DDL changes. */
declare(strict_types=1);
// Explicit test contract; does not enable these mappings in application processes.
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');
putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by');
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();require __DIR__.'/../models/DeliveryModel.php';
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
$f=week4Fixture();$db=getDbConnection();$db->exec(file_get_contents(__DIR__.'/../../schema/week4_delivery_personnel_assignment.sql'));
$f['datadir']=realpath($db->query('SELECT @@datadir')->fetchColumn());$now=DeliveryLateAlertService::databaseNow();$m=$f['ids']['area_manager'];
function delivery(string $status='pending',?DateTimeImmutable $end=null,?int $manager=null,int $area=1):int{
 global $db,$m;$id=week4Delivery($manager??$m,$area,$status);
 if($end)$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$end->modify('-1 hour')->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$id]);return $id;
}
function amount(int $id):int{global $db;$s=$db->prepare('SELECT COUNT(*) FROM notifications WHERE event_key LIKE ?');$s->execute(['delivery:'.$id.':late:%']);return (int)$s->fetchColumn();}
$before=delivery('assigned',$now->modify('-29 minutes -59 seconds'));$boundary=delivery('in_transit',$now->modify('-30 minutes'));$after=delivery('pending',$now->modify('-31 minutes'));$missing=delivery();
check(DeliveryLateAlertService::check($before,$now)['status']==='not_late','One second before boundary');
check(DeliveryLateAlertService::check($boundary,$now)['status']==='created','At boundary inclusive');
check(DeliveryLateAlertService::check($after,$now)['status']==='created','After boundary pending unfinished');
check(DeliveryLateAlertService::check($missing,$now)['status']==='deadline_unavailable','No deadline invented from creation/pickup');
check(DeliveryLateAlertService::check($boundary,$now)['status']==='duplicate'&&amount($boundary)===1,'Repeated checks deduplicate');
putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES=0');check(DeliveryLateAlertService::check($boundary,$now)['status']==='duplicate','Grace change does not duplicate occurrence');putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES');
foreach(['delivered','cancelled'] as $status){$id=delivery($status,$now->modify('-2 hours'));check(DeliveryLateAlertService::check($id,$now)['status']==='not_late'&&amount($id)===0,'Terminal suppressed '.$status);}
$invalid=delivery('pending',$now->modify('-2 hours'),$f['ids']['manager_foreign']);check(DeliveryLateAlertService::check($invalid,$now)['status']==='recipient_unavailable'&&amount($invalid)===0,'Cross-area manager rejected');
$foreign=delivery('pending',$now->modify('-2 hours'),$f['ids']['manager_foreign'],2);check(DeliveryLateAlertService::check($foreign,$now)['status']==='created','Only correct foreign-area manager notified');
$s=$db->prepare('SELECT user_id FROM notifications WHERE event_key LIKE ?');$s->execute(['delivery:'.$foreign.':late:%']);check((int)$s->fetchColumn()===$f['ids']['manager_foreign'],'Recipient is responsible manager, not broadcast');
check(NotificationModel::unreadCount($m)===2,'Responsible recipient unread count');
$notice=NotificationModel::listing($m,1,50,false,'delivery')['items'][0];check(str_starts_with($notice['link'],'/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=active&q='),'Safe scoped deep link');
check(NotificationModel::markRead($f['ids']['manager_peer'],(int)$notice['notification_id'])===0,'Other manager cannot mark recipient event');
check(NotificationModel::markRead($m,(int)$notice['notification_id'])===1,'Recipient mark-one');check(NotificationModel::markRead($m,null)===1,'Recipient mark-all');
$db->prepare('UPDATE area_managers SET area_id=2 WHERE user_id=?')->execute([$m]);check(NotificationModel::listing($m,1,50,false,'delivery')['total']===0,'Old-area notices hidden after manager move');$db->prepare('UPDATE area_managers SET area_id=1 WHERE user_id=?')->execute([$m]);
$db->prepare('UPDATE deliveries SET assigned_by=? WHERE delivery_id=?')->execute([$f['ids']['manager_peer'],$boundary]);check(DeliveryLateAlertService::check($boundary,$now)['status']==='duplicate'&&amount($boundary)===1,'One occurrence globally across manager reassignment');
check(NotificationModel::listing($m,1,50,false,'delivery')['total']===1,'Former responsible manager cannot read reassigned notice');
foreach(['suspended','banned'] as $status){$id=delivery('pending',$now->modify('-2 hours'));$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$m]);try{check(DeliveryLateAlertService::check($id,$now)['status']==='recipient_unavailable'&&amount($id)===0,'Inactive responsible manager denied '.$status);check(NotificationModel::listing($m,1,50,false,'delivery')['total']===0,'Inactive notices hidden');}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$m]);}}
$id=delivery('pending',$now->modify('-2 hours'));$db->exec('UPDATE areas SET is_active=0 WHERE area_id=1');try{check(DeliveryLateAlertService::check($id,$now)['status']==='recipient_unavailable','Inactive area denied');}finally{$db->exec('UPDATE areas SET is_active=1 WHERE area_id=1');}
$newEnd=$now->modify('-45 minutes');$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$newEnd->modify('-1 hour')->format('Y-m-d H:i:s'),$newEnd->format('Y-m-d H:i:s'),$after]);check(DeliveryLateAlertService::check($after,$now)['status']==='created'&&amount($after)===2,'Rescheduled deadline is a new occurrence');
$rollback=delivery('pending',$now->modify('-2 hours'));$snapshot=$db->query('SELECT * FROM deliveries WHERE delivery_id='.$rollback)->fetch();
$db->exec("CREATE TRIGGER week6_notification_failure BEFORE INSERT ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback test'");
try{try{DeliveryLateAlertService::check($rollback,$now);throw new LogicException('Expected failure');}catch(RuntimeException $e){check(amount($rollback)===0&&!$db->inTransaction(),'Failed notification rolled back');}}finally{$db->exec('DROP TRIGGER week6_notification_failure');}
check($db->query('SELECT * FROM deliveries WHERE delivery_id='.$rollback)->fetch()===$snapshot,'Checker never alters source records');
check(DeliveryLateAlertService::check($rollback,$now)['status']==='created','Retry after rollback succeeds once');
try{DeliveryModel::transition($m,$missing,0,'failed');throw new LogicException('Unsupported failure accepted');}catch(DomainException $e){check($e->getCode()===422&&amount($missing)===0,'Failed transition remains unavailable; no fabricated failed event');}
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=disabled');check(!DeliveryLateAlertService::supported(),'Explicit unmapped configuration fails closed');putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');
$db->exec('ALTER TABLE notifications DROP INDEX uq_notifications_user_event');try{check(DeliveryLateAlertService::check($missing,$now)['status']==='unavailable','Incomplete dedup schema fails closed');}finally{$db->exec('ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_user_event(user_id,event_key)');}
// Keep the one-second boundary fixture from becoming newly late between live sweeps.
$db->prepare("UPDATE deliveries SET status='cancelled' WHERE delivery_id=?")->execute([$before]);
// Keyset pagination must reach later rows even when lower IDs are already notified.
$last=0;
for($i=0;$i<105;$i++)$last=delivery('pending',$now->modify('-2 hours'));
$sweep=DeliveryLateAlertService::sweep();
check($sweep['available']&&$sweep['checked']>=105&&amount($last)===1,'Sweep crosses batch boundary without starvation');
$repeat=DeliveryLateAlertService::sweep();
check($repeat['created']===0&&amount($last)===1,'Repeated automatic sweeps do not duplicate notices');
// Independent process races use current DB time and fresh explicit deadlines.
$f['races']=[];for($i=0;$i<3;$i++)$f['races'][]=delivery('pending',$now->modify('-2 hours'));
file_put_contents(__DIR__.'/../../tmp/week6-alert-fixture.json',json_encode($f,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
echo "PASS: $checks real late-event/boundary/recipient/privacy/replay/rollback/configuration checks. Failure alerts are covered in operations_test.php.\n";
