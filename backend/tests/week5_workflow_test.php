<?php
/** Prompt 3 uses only the guarded isolated synthetic Week 5 fixture. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/week4_fixture.php'; week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database'])) throw new RuntimeException('Synthetic fixture required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);
require __DIR__.'/../models/ComplaintActionModel.php';
$db=getDbConnection(); $ids=$f['ids']; $checks=0;
function check(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function reject(callable $fn,int $code):void {try{$fn();}catch(Throwable $e){check(!$code || $e->getCode()===$code,'Expected rejection '.$code);return;}throw new RuntimeException('Expected rejection');}
function complaint(string $status='open'):int {global $db,$ids;$id=ComplaintModel::insert($ids['customer'],'customer',$ids['renting_party'],['category'=>'Other','subject'=>'Prompt3 synthetic','description'=>'Synthetic workflow'],null);$db->prepare('UPDATE complaints SET status=? WHERE complaint_id=?')->execute([$status,$id]);return $id;}
foreach(ComplaintModel::STATUSES as $from) foreach(ComplaintModel::STATUSES as $to){
 $id=complaint($from);
 $run=fn()=>ComplaintActionModel::changeStatus($id,$to,$ids['admin'],0,'Synthetic decision <script>private</script>');
 if(!in_array($to,ComplaintModel::TRANSITIONS[$from],true)){reject($run,422);check((int)ComplaintModel::find($id)['complaint_version']===0,'Rejected transition unchanged');continue;}
 $row=$run();check($row['status']===$to && (int)$row['complaint_version']===1,'Permitted transition');
 $audit=$db->query('SELECT * FROM complaint_actions WHERE complaint_id='.$id)->fetchAll();
 check(count($audit)===1 && $audit[0]['previous_status']===$from && $audit[0]['new_status']===$to && (int)$audit[0]['actor_user_id']===$ids['admin'] && $audit[0]['created_at']!==null,'Atomic audit snapshots');
 if($to!=='under_review'){$prefix=['resolved'=>'resolved','dismissed'=>'dismissed','escalated'=>'escalated'][$to];$text=['resolved'=>'resolution_outcome','dismissed'=>'dismissal_reason','escalated'=>'escalation_reason'][$to];check($row[$text]==='Synthetic decision <script>private</script>' && (int)$row[$prefix.'_by']===$ids['admin'] && $row[$prefix.'_at']!==null,'Decision persisted');}
 reject($run,409);check((int)$db->query('SELECT COUNT(*) FROM complaint_actions WHERE complaint_id='.$id)->fetchColumn()===1,'Duplicate request no audit');
}
foreach(['resolved','dismissed','escalated'] as $status){
 $id=complaint('under_review');
 foreach([null,'','   ',str_repeat('x',2001)] as $reason) reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids['admin'],0,$reason),422);
 foreach(['customer','renting_party','area_manager','manager_foreign'] as $key)reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids[$key],0,'Reason'),403);
 foreach(['suspended','banned'] as $state){$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$ids['admin']]);reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids['admin'],0,'Reason'),403);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin']]);}
 reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids['admin'],null,'Reason'),422);
 reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids['admin'],1,'Reason'),409);
 $before=serialize(ComplaintModel::find($id));
 $db->exec("CREATE TRIGGER prompt3_audit_failure BEFORE INSERT ON complaint_actions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 reject(fn()=>ComplaintActionModel::changeStatus($id,$status,$ids['admin'],0,'Reason'),0);
 check(serialize(ComplaintModel::find($id))===$before && (int)$db->query('SELECT COUNT(*) FROM complaint_actions WHERE complaint_id='.$id)->fetchColumn()===0,'Rollback decision metadata version audit');
 $db->exec('DROP TRIGGER prompt3_audit_failure');
 $db->beginTransaction();ComplaintActionModel::changeStatus($id,$status,$ids['admin'],0,'Reason');$db->rollBack();check(serialize(ComplaintModel::find($id))===$before,'Nested rollback preserved');
}
$id=complaint();
reject(fn()=>ComplaintActionModel::changeStatus($id,'under_review',$ids['admin'],0,str_repeat('x',2001)),422);
check((int)ComplaintModel::find($id)['complaint_version']===0,'Optional review reason length enforced');
$queueLabel='Queue '.bin2hex(random_bytes(6));
$queue=[];for($i=0;$i<5;$i++){$id=complaint('under_review');$queue[]=$id;$db->prepare('UPDATE complaints SET subject=? WHERE complaint_id=?')->execute([$queueLabel,$id]);ComplaintActionModel::changeStatus($id,'escalated',$ids['admin'],0,'Private investigation');}
$pages=[];for($page=1;$page<=3;$page++){$result=ComplaintModel::listing(null,$queueLabel,'escalated','Other','complaint_id','desc',$page,2);check($result['total']===5,'Escalation queue total before pagination');$pages=array_merge($pages,array_column($result['items'],'complaint_id'));}
check($pages===array_reverse($queue),'Queue deterministic pages');
// Retain fresh review/open items for concurrency and browser tests.
$f['workflow_races']=[complaint('under_review'),complaint('under_review')];$f['workflow_browser']=complaint();
file_put_contents(__DIR__.'/../../tmp/week5-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Prompt 3 workflow checks\n";
