<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week8_fixture.php';
require __DIR__.'/../models/AnalyticsModel.php';
if(in_array('--legacy',$argv,true)){
    $legacy=week4Fixture(false);$before=getDbConnection()->query("SHOW COLUMNS FROM deliveries LIKE 'scheduled_end_at'")->fetch();
    $admin=AnalyticsModel::admin($legacy['ids']['admin']);$area=AnalyticsModel::area($legacy['ids']['area_manager']);
    if($before!==false || $admin['open_complaints']!==0 || $area['active_deliveries']!==0 || $area['delayed_deliveries']['value']!==null)throw new RuntimeException('Legacy baseline failed');
    echo "PASS: 4 numbered-only legacy dashboard compatibility checks; no optional SQL installed\n";exit;
}
$f=week8Fixture(); $db=getDbConnection(); $ids=$f['ids']; $checks=0;
function check(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function reject(callable $fn,int $code):void {try{$fn();}catch(DomainException $e){check($e->getCode()===$code,'Expected rejection '.$code);return;}throw new RuntimeException('Expected rejection');}
$a=AnalyticsModel::admin($ids['admin'],['from'=>$f['today'],'to'=>$f['today']]);
check($a['total_users']===15 && array_sum($a['users_by_role'])===15,'All roles including inactive accounts counted once');
foreach(AnalyticsModel::ROLES as $role)check(isset($a['users_by_role'][$role]),'Role zero-capable key '.$role);
check($a['open_complaints']===2 && $a['unresolved_complaints']===4,'Open versus unresolved current statuses');
check($a['documents']===['pending'=>2,'verified_today'=>1,'rejected'=>1],'Individual documents not unique-account aggregates');
check($a['trends']['complaints']===[['date'=>$f['today'],'count'=>5]],'Local complaint midnight boundaries');
check($a['trends']['documents'][0]['count']===4,'Document submission trend');
check($a['trends']['registrations'][0]['count']===15,'Registration trend');
foreach(['rentals','revenue','commission','verification_accounts'] as $metric)check($a[$metric]['available']===false && $a[$metric]['value']===null,'Unavailable is not zero '.$metric);
$m=AnalyticsModel::area($ids['area_manager']);
check($m['deliveries_today']===3,'Half-open scheduled day excludes null, yesterday and tomorrow');
check($m['active_deliveries']===2,'Assigned and in-transit only, not pending');
check($m['drivers']['free_drivers']===1,'Free drivers exclude future/multiple holds, busy and suspended');
check($m['vehicles']['free']===0 && $m['vehicles']['total']===5,'Vehicle holds/maintenance/retired/orphan exclude false availability');
check($m['drivers']['active_drivers']===4,'Active driver count excludes suspended and foreign');
foreach(['delayed_deliveries','maintenance_queue','technician_availability'] as $metric)check(!$m[$metric]['available'] && $m[$metric]['value']===null,'Blocked area metric '.$metric);
$foreign=AnalyticsModel::area($ids['manager_foreign']); check($foreign['active_deliveries']===1 && $foreign['deliveries_today']===1,'Foreign area isolated');
$empty=AnalyticsModel::area($ids['manager_empty']);check($empty['active_deliveries']===0 && $empty['drivers']['free_drivers']===0 && $empty['vehicles']['free']===0,'Empty area has real zeros');
$old=AnalyticsModel::admin($ids['admin'],['from'=>'2000-01-01','to'=>'2000-01-03']);
foreach($old['trends'] as $series)check(count($series)===3 && array_sum(array_column($series,'count'))===0,'Bounded zero-filled empty trend');
foreach([['from'=>'2026-02-30'],['from'=>[]],['from'=>'2026-12-01','to'=>'2026-11-30'],['from'=>'2000-01-01','to'=>'2026-12-01'],['area_id'=>'2'],['from'=>"2026-01-01' OR 1=1 --"],['from'=>'0000-01-01']] as $input)reject(fn()=>AnalyticsModel::admin($ids['admin'],$input),422);
check(AnalyticsModel::dateRange(['from'=>'2024-02-29','to'=>'2024-02-29'],'2024-03-01')['exclusive_end']==='2024-03-01','Leap date');
check(AnalyticsModel::dateRange(['from'=>'2026-01-01','to'=>'2026-04-02'],'2026-04-02')['to']==='2026-04-02','92-day limit accepted');
reject(fn()=>AnalyticsModel::dateRange(['from'=>'2026-01-01','to'=>'2026-04-03'],'2026-04-03'),422);
reject(fn()=>AnalyticsModel::area($ids['area_manager'],['area_id'=>'2']),422);
reject(fn()=>AnalyticsModel::area($ids['admin']),403);reject(fn()=>AnalyticsModel::admin($ids['area_manager']),403);
$db->beginTransaction();
try {
    $db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$ids['admin']]);
    reject(fn()=>AnalyticsModel::admin($ids['admin']),403);check($db->inTransaction(),'Caller transaction preserved on rejection');
} finally {$db->rollBack();}
foreach(['unassigned','inactive','revoked'] as $case){$db->beginTransaction();try{
    if($case==='unassigned')$db->prepare('UPDATE area_managers SET area_id=NULL WHERE user_id=?')->execute([$ids['area_manager']]);
    if($case==='inactive')$db->exec('UPDATE areas SET is_active=0 WHERE area_id=1');
    if($case==='revoked')$db->prepare("UPDATE users SET account_status='banned' WHERE user_id=?")->execute([$ids['area_manager']]);
    reject(fn()=>AnalyticsModel::area($ids['area_manager']),$case==='revoked'?403:409);
}finally{$db->rollBack();}}
check(!$db->inTransaction(),'Owned snapshots closed');
check($db->query('SELECT @@session.time_zone')->fetchColumn()==='+05:30','Database timezone is pinned to Sri Lanka');
try{
    $db->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-31 00:00:00')");
    $clock=AnalyticsModel::admin($ids['admin']);$day=AnalyticsModel::area($ids['area_manager']);
    check($clock['range']['to']==='2026-12-31' && $clock['range']['from']==='2026-12-02','Default trend dates derive from database local midnight, not browser clock');
    check($day['today']==='2026-12-31' && $day['deliveries_today']===0,'Today derives from current SQL clock in same snapshot');
}finally{$db->exec('SET timestamp=0');}
// Real persistence failure must propagate without invented zeros or leaked SQL response.
$db->exec('RENAME TABLE credential_docs TO week8_hidden_docs');
try{try{AnalyticsModel::admin($ids['admin']);throw new LogicException('Expected DB failure');}catch(PDOException $e){check(!$db->inTransaction(),'Failure snapshot rolled back');}}finally{$db->exec('RENAME TABLE week8_hidden_docs TO credential_docs');}
check(!str_contains(json_encode($a),'password_hash') && !str_contains(json_encode($a),'Synthetic private'),'No personal/complaint content in aggregates');
echo "PASS: $checks Week 8 real aggregate/date/area/eligibility/zero/unavailable/authorization/rollback/failure checks\n";
