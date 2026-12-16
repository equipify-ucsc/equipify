<?php
/** Hold an actor lock while another process tries to mutate; revoke before release. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Isolated fixture required.');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
$actor=$f['ids']['admin_peer'];$id=$f['sanction_revocation']['complaint'];
$before=serialize([$db->query("SELECT * FROM complaints WHERE complaint_id=$id")->fetch(),$db->query("SELECT * FROM complaint_actions WHERE complaint_id=$id")->fetchAll()]);
foreach(['sanction_suspend','sanction_ban'] as $action){
 $db->beginTransaction();$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$actor]);
 $job=base64_encode(json_encode(['id'=>$id,'actor'=>$actor,'action'=>$action]));
 $p=proc_open([PHP_BINARY,__DIR__.'/week5_worker.php',$f['database'],$job],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('Worker failed to start.');
 try{
  check(trim(fgets($pipes[1]))==='READY','Separate mutation process ready');
  fwrite($pipes[0],"GO\n");fclose($pipes[0]);
  // Windows pipes cannot reliably be read nonblockingly. MariaDB can wait in
  // statement statistics before publishing INNODB_LOCK_WAITS, so observe the
  // pending actor locking statement on this isolated DB before releasing it.
  $waiting=false;$deadline=microtime(true)+10;
  do {
   $probe=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() AND DB = ? AND INFO LIKE 'SELECT user_id, role, account_status FROM users%'");
   $probe->execute([$f['database']]);$waiting=(int)$probe->fetchColumn()>0;
   if($waiting)break;usleep(50000);
  }while(microtime(true)<$deadline);
  $db->commit();$output=stream_get_contents($pipes[1]);
  check($waiting,'Actor authorization locking read waits for revoke transaction');
  check((json_decode(trim($output),true)['status']??null)===403,'Revoked actor denied after current locking read');
  check(serialize([$db->query("SELECT * FROM complaints WHERE complaint_id=$id")->fetch(),$db->query("SELECT * FROM complaint_actions WHERE complaint_id=$id")->fetchAll()])===$before,'Revoked mutation left complaint/audit unchanged');
 }finally{
  if($db->inTransaction())$db->rollBack();
  fclose($pipes[1]);fclose($pipes[2]);proc_terminate($p);proc_close($p);
  $db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$actor]);
 }
}
// Recheck the target after a concurrent role/status change commits ahead of its lock.
foreach (['role'=>'admin','account_status'=>'banned'] as $field=>$value) {
 $target=$f['sanction_revocation']['target'];
 $db->beginTransaction();$db->prepare("UPDATE users SET $field=? WHERE user_id=?")->execute([$value,$target]);
 $job=base64_encode(json_encode(['id'=>$id,'actor'=>$actor,'action'=>'sanction_suspend']));
 $p=proc_open([PHP_BINARY,__DIR__.'/week5_worker.php',$f['database'],$job],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 try {
  check(trim(fgets($pipes[1]))==='READY','Target race worker ready');fwrite($pipes[0],"GO\n");fclose($pipes[0]);
  $waiting=false;$deadline=microtime(true)+10;
  do {$probe=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND DB=? AND INFO LIKE 'SELECT user_id, role, account_status FROM users%'");$probe->execute([$f['database']]);$waiting=(int)$probe->fetchColumn()>0;if($waiting)break;usleep(50000);}while(microtime(true)<$deadline);
  $db->commit();$result=json_decode(trim(stream_get_contents($pipes[1])),true);
  check($waiting,'Target locking read waits');check(($result['status']??null)===($field==='role'?403:409),'Current target authority/state revalidated');
  check((int)$db->query("SELECT complaint_version FROM complaints WHERE complaint_id=$id")->fetchColumn()===0 && (int)$db->query("SELECT COUNT(*) FROM account_sanctions WHERE target_user_id=$target")->fetchColumn()===0,'Target race no mutation');
 } finally {if($db->inTransaction())$db->rollBack();fclose($pipes[1]);fclose($pipes[2]);proc_terminate($p);proc_close($p);$db->prepare("UPDATE users SET role='renting_party',account_status='active' WHERE user_id=?")->execute([$target]);}
}
echo "PASS: $checks Prompt 4 concurrent actor/target revalidation checks\n";
