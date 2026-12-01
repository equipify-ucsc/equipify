<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);
require __DIR__.'/../models/UserModel.php';require __DIR__.'/../models/ComplaintModel.php';
$db=getDbConnection();$ids=$f['ids'];$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function reject(callable $fn,int $code=0):void{try{$fn();}catch(Throwable $e){check(!$code||$e->getCode()===$code,'Expected rejection '.$code);return;}throw new RuntimeException('Expected rejection');}
function target():int{global $db;$key=bin2hex(random_bytes(6));$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'renting_party','Synthetic sanction '.$key,'077'.random_int(1000000,9999999)]);return (int)$db->lastInsertId();}
function complaint(int $target,string $status='under_review'):int{global $ids,$db;$id=ComplaintModel::insert($ids['customer'],'customer',$target,['category'=>'Other','subject'=>'Prompt4 synthetic','description'=>'Synthetic sanctions'],null);$db->prepare('UPDATE complaints SET status=? WHERE complaint_id=?')->execute([$status,$id]);return $id;}
$historical=target();$db->prepare("UPDATE users SET account_status='suspended',status_reason='Historical metadata' WHERE user_id=?")->execute([$historical]);
$before=serialize([$db->query('SELECT * FROM users ORDER BY user_id')->fetchAll(),$db->query('SELECT * FROM complaints ORDER BY complaint_id')->fetchAll(),$db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll()]);
check(!UserModel::sanctionHistorySupported(),'Pending sanctions');reject(fn()=>UserModel::sanction($historical,$ids['admin'],'banned','Reason'),409);
$sql=file_get_contents(__DIR__.'/../../schema/extensions/week5_account_sanctions.pending.sql');[$table,$rest]=explode('ALTER TABLE complaint_actions',$sql,2);$db->exec($table);
check(!UserModel::sanctionHistorySupported(),'Partial migration fails closed');reject(fn()=>UserModel::sanction($historical,$ids['admin'],'banned','Reason'),409);
$db->exec('ALTER TABLE complaint_actions'.$rest);
check(!UserModel::sanctionHistorySupported(),'Base sanction enum requires compatibility extension');
$oldSanctionColumns=$db->query('SELECT * FROM account_sanctions')->fetchAll();
$oldActionValues=$db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll();
$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week5_sanction_status_compatibility.pending.sql'));
check($db->query('SELECT * FROM account_sanctions')->fetchAll()===$oldSanctionColumns&&$db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll()===$oldActionValues,'Compatibility extension preserves historical rows/values');
check(UserModel::sanctionHistorySupported(),'Complete sanctions support');
// New nullable action fields excluded to compare every original audit field.
$oldActions=unserialize($before)[2];$newActions=$db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll();foreach($oldActions as $i=>$row)foreach($row as $key=>$value)check($newActions[$i][$key]===$value,'Original audit value preserved');
check(serialize([$db->query('SELECT * FROM users ORDER BY user_id')->fetchAll(),$db->query('SELECT * FROM complaints ORDER BY complaint_id')->fetchAll()])===serialize(array_slice(unserialize($before),0,2)),'User complaint migration preservation');
check(UserModel::sanctionHistory($historical)===[],'No invented historical audits');
foreach(['under_review','escalated'] as $status){
 $target=target();$id=complaint($target,$status);
 $row=UserModel::sanction(999999,$ids['admin'],'suspended','Private suspension',$id,0);
 check((int)$row['user_id']===$target&&$row['account_status']==='suspended','Derived target suspension');
 check(ComplaintModel::find($id)['status']===$status&&(int)ComplaintModel::find($id)['complaint_version']===1,'Independent complaint status version');
 $history=UserModel::sanctionHistory($target);$audit=$db->query('SELECT * FROM complaint_actions WHERE complaint_id='.$id)->fetchAll();
 check(count($history)===1&&(int)$history[0]['complaint_id']===$id&&$history[0]['previous_status']==='active'&&$history[0]['created_at']!==null,'Linked sanction audit');
 check(count($audit)===1&&(int)$audit[0]['sanction_id']===(int)$history[0]['sanction_id']&&$audit[0]['previous_account_status']==='active'&&$audit[0]['new_account_status']==='suspended','Complaint audit linkage');
 reject(fn()=>UserModel::sanction(0,$ids['admin'],'suspended','Duplicate',$id,0),409);
 $same=UserModel::sanction(0,$ids['admin'],'suspended','Repeat',$id,1);check($same===$row&&count(UserModel::sanctionHistory($target))===1&&(int)ComplaintModel::find($id)['complaint_version']===1,'Repeated sanction no-op');
 UserModel::sanction(0,$ids['admin'],'banned','Private ban',$id,1);check(count(UserModel::sanctionHistory($target))===2&&(int)ComplaintModel::find($id)['complaint_version']===2,'Ban persisted');
 reject(fn()=>UserModel::sanction(0,$ids['admin'],'suspended','Downgrade',$id,2),409);
 reject(fn()=>$db->exec('UPDATE account_sanctions SET reason=reason WHERE target_user_id='.$target));reject(fn()=>$db->exec('DELETE FROM account_sanctions WHERE target_user_id='.$target));
 reject(fn()=>$db->exec('DELETE FROM users WHERE user_id='.$target));reject(fn()=>$db->exec('DELETE FROM complaints WHERE complaint_id='.$id));
}
foreach(['open','resolved','dismissed'] as $status){$target=target();$id=complaint($target,$status);reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Reason',$id,0),422);check(UserModel::findById($target)['account_status']==='active','Invalid complaint unchanged');}
$target=target();$id=complaint($target);
foreach(['',' ',str_repeat('x',256)] as $reason)reject(fn()=>UserModel::sanction(0,$ids['admin'],'suspended',$reason,$id,0),422);
foreach(['customer','area_manager','renting_party'] as $key)reject(fn()=>UserModel::sanction(0,$ids[$key],'suspended','Reason',$id,0),403);
foreach(['suspended','banned'] as $state){$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$ids['admin']]);reject(fn()=>UserModel::sanction(0,$ids['admin'],'suspended','Reason',$id,0),403);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin']]);}
foreach(['admin','area_manager'] as $key){reject(fn()=>UserModel::sanction($ids[$key],$ids['admin'],'banned','Protected'),403);$db->prepare('UPDATE complaints SET against_user_id=? WHERE complaint_id=?')->execute([$ids[$key],$id]);reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Protected',$id,0),403);}
$db->prepare('UPDATE complaints SET against_user_id=? WHERE complaint_id=?')->execute([$target,$id]);
reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Reason',$id,null),422);reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Reason',$id,9),409);
reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Reason',999999,0),404);
$missing=target();$missingComplaint=complaint($missing);$db->exec('DELETE FROM users WHERE user_id='.$missing);reject(fn()=>UserModel::sanction(0,$ids['admin'],'banned','Reason',$missingComplaint,0),409);
foreach(['account_sanctions','complaint_actions'] as $table){
 $fingerprint=serialize([UserModel::findById($target),ComplaintModel::find($id),UserModel::sanctionHistory($target)]);
 $db->exec("CREATE TRIGGER prompt4_failure BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 reject(fn()=>UserModel::sanction(0,$ids['admin'],'suspended','Reason',$id,0));
 check(serialize([UserModel::findById($target),ComplaintModel::find($id),UserModel::sanctionHistory($target)])===$fingerprint,'Atomic rollback at '.$table);
 check((int)$db->query('SELECT COUNT(*) FROM complaint_actions WHERE complaint_id='.$id)->fetchColumn()===0,'No partial complaint audit');$db->exec('DROP TRIGGER prompt4_failure');
}
$db->beginTransaction();UserModel::sanction(0,$ids['admin'],'suspended','Reason',$id,0);$db->rollBack();check(UserModel::findById($target)['account_status']==='active','Nested caller rollback');
$standalone=target();UserModel::sanction($standalone,$ids['admin'],'suspended','Standalone');$history=UserModel::sanctionHistory($standalone);check(count($history)===1&&$history[0]['complaint_id']===null,'Standalone audit preserved');
UserModel::sanction($standalone,$ids['admin'],'suspended','Duplicate');check(count(UserModel::sanctionHistory($standalone))===1,'Standalone no duplicate');
$f['sanction_races']=[];for($i=0;$i<4;$i++){$t=target();$f['sanction_races'][]=['target'=>$t,'complaint'=>complaint($t)];}
$t=target();$f['sanction_revocation']=['target'=>$t,'complaint'=>complaint($t)];
$t=target();$browserComplaint=complaint($t);$db->prepare('UPDATE complaints SET subject=? WHERE complaint_id=?')->execute(['Prompt4 browser fixture',$browserComplaint]);$f['sanction_browser']=['target'=>$t,'complaint'=>$browserComplaint];
file_put_contents(__DIR__.'/../../tmp/week5-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Prompt 4 sanction/migration/atomicity checks; TEST_DATABASE=".$f['database']."\n";
