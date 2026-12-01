<?php
/** Fresh isolated legacy sanction history plus deactivated-status compatibility. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';$f=week4Fixture();$db=getDbConnection();$ids=$f['ids'];
require __DIR__.'/../models/ComplaintModel.php';require __DIR__.'/../models/UserModel.php';
foreach(['complaint_classification','complaint_workflow','account_sanctions'] as $name)$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week5_'.$name.'.pending.sql'));
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
$id=ComplaintModel::insert($ids['customer'],'customer',$ids['renting_party'],['category'=>'Other','subject'=>'Historical compatibility fixture','description'=>'Synthetic history'],null);
$db->prepare("UPDATE complaints SET status='under_review',complaint_version=1 WHERE complaint_id=?")->execute([$id]);
$db->prepare("UPDATE users SET account_status='suspended',status_reason='Known synthetic prior sanction',status_changed_by=?,status_changed_at=CURRENT_TIMESTAMP WHERE user_id=?")->execute([$ids['admin'],$ids['renting_party']]);
$db->prepare("INSERT INTO account_sanctions(target_user_id,complaint_id,actor_user_id,action_type,previous_status,new_status,reason) VALUES(?,?,?,'suspend','active','suspended','Known synthetic prior sanction')")->execute([$ids['renting_party'],$id,$ids['admin']]);$sanction=(int)$db->lastInsertId();
$db->prepare("INSERT INTO complaint_actions(complaint_id,actor_user_id,action_type,description,previous_status,new_status,sanction_id,previous_account_status,new_account_status) VALUES(?,?,'account_suspended','Known synthetic prior sanction','under_review','under_review',?,'active','suspended')")->execute([$id,$ids['admin'],$sanction]);
$tables=['users','complaints','complaint_actions','account_sanctions','notifications'];$before=[];foreach($tables as $table)$before[$table]=$db->query('SELECT * FROM '.$table)->fetchAll();
check(!UserModel::sanctionHistorySupported(),'Legacy sanction enum fails closed');
$sql=file_get_contents(__DIR__.'/../../schema/extensions/week5_sanction_status_compatibility.pending.sql');[$first,$second]=explode('ALTER TABLE complaint_actions',$sql,2);$db->exec($first);check(!UserModel::sanctionHistorySupported(),'Partially extended status enums fail closed');$db->exec('ALTER TABLE complaint_actions'.$second);check(UserModel::sanctionHistorySupported(),'All dependent status enums compatible');
foreach($tables as $table)check($db->query('SELECT * FROM '.$table)->fetchAll()===$before[$table],'Historical fields preserved '.$table);
foreach([false,true] as $linked)foreach(['suspended','banned'] as $status){
 $key=bin2hex(random_bytes(5));$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'renting_party','Synthetic compatibility target','077'.random_int(1000000,9999999)]);$target=(int)$db->lastInsertId();$complaint=null;
 if($linked){$complaint=ComplaintModel::insert($ids['customer'],'customer',$target,['category'=>'Other','subject'=>'Deactivated compatibility','description'=>'Synthetic'],null);$db->prepare("UPDATE complaints SET status='under_review' WHERE complaint_id=?")->execute([$complaint]);}
 $db->prepare("UPDATE users SET account_status='deactivated' WHERE user_id=?")->execute([$target]);
 $result=UserModel::sanction($target,$ids['admin'],$status,'Existing policy compatibility',$complaint,$linked?0:null);$history=UserModel::sanctionHistory($target);
 check($result['account_status']===$status,'Existing deactivated transition supported');check(count($history)===1&&$history[0]['previous_status']==='deactivated'&&$history[0]['new_status']===$status,'Accurate deactivated sanction history');
 if($linked){$audit=$db->query('SELECT * FROM complaint_actions WHERE complaint_id='.$complaint)->fetch();check($audit['previous_account_status']==='deactivated'&&$audit['new_account_status']===$status&&(int)ComplaintModel::find($complaint)['complaint_version']===1,'Linked deactivated snapshots/version');}
}
$db->prepare("UPDATE users SET account_status='deactivated' WHERE user_id=?")->execute([$ids['admin']]);try{UserModel::sanction($ids['driver_foreign'],$ids['admin'],'banned','Denied');throw new RuntimeException('Expected inactive actor rejection');}catch(DomainException $e){check($e->getCode()===403,'Deactivated actor denied');}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin']]);}
echo "PASS: $checks sanction status compatibility/install/upgrade checks; TEST_DATABASE=".$f['database']."\n";
