<?php
/** Separate-process verification/actor races on this run's isolated fixture. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage3-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);
require __DIR__.'/../services/DocumentVerificationService.php';require __DIR__.'/../services/ProfileMutationService.php';
$db=getDbConnection();$db->exec('SET SESSION innodb_lock_wait_timeout=5');$ids=$f['ids'];
if(($argv[1]??'')==='--worker'){
 echo "READY\n";flush();if(trim(fgets(STDIN))!=='GO')exit(2);
 try{
  if($argv[2]==='document')$ok=DocumentVerificationService::decide(['credential_doc_id'=>(int)$argv[3]],$argv[5],(int)$argv[4],$argv[5]==='rejected'?'Synthetic reason':null);
  else $ok=ProfileMutationService::run((int)$argv[4],'customer',function($u){getDbConnection()->prepare('UPDATE users SET full_name=? WHERE user_id=?')->execute(['Forbidden stale write',$u['user_id']]);return true;});
  echo json_encode(['status'=>$ok?200:409])."\n";
 }catch(Throwable $e){echo json_encode(['status'=>$e instanceof DomainException?$e->getCode():500])."\n";}
 exit;
}
$checks=0;function check(bool $ok,string $s):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$s);$checks++;}
function worker(string $kind,int $doc,int $actor,string $decision):array{
 $p=proc_open([PHP_BINARY,'-d','disable_functions=mail',__FILE__,'--worker',$kind,(string)$doc,(string)$actor,$decision],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($p)||trim(fgets($pipes[1]))!=='READY')throw new RuntimeException('Worker startup');return [$p,$pipes];
}
function finish(array $job):int{[$p,$pipes]=$job;fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($err);return json_decode(trim($out),true,512,JSON_THROW_ON_ERROR)['status'];}
$doc=$f['doc_race'];$a=worker('document',$doc,$ids['admin'],'verified');$b=worker('document',$doc,$ids['admin_peer'],'rejected');fwrite($a[1][0],"GO\n");fflush($a[1][0]);fwrite($b[1][0],"GO\n");fflush($b[1][0]);$r=[finish($a),finish($b)];sort($r);check($r===[200,409],'One winning review and one duplicate conflict');
$stmt=$db->prepare('SELECT * FROM credential_docs WHERE credential_doc_id=?');$stmt->execute([$doc]);$after=$stmt->fetch();check(in_array((int)$after['verified_by'],[$ids['admin'],$ids['admin_peer']],true)&&$after['verified_at']!==null,'One actual actor/time decision');
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'other',?)")->execute([$ids['freelance_worker'],$after['file_url']]);$fresh=(int)$db->lastInsertId();
$db->beginTransaction();$db->prepare("UPDATE users SET account_status='banned' WHERE user_id=?")->execute([$ids['admin_peer']]);$a=worker('document',$fresh,$ids['admin_peer'],'verified');fwrite($a[1][0],"GO\n");fflush($a[1][0]);usleep(150000);$db->commit();check(finish($a)===403,'Revoked Admin fails after waiting for actor lock');
$stmt->execute([$fresh]);check($stmt->fetch()['verification_status']==='pending','Revoked decision leaves document pending');$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin_peer']]);
$customer=$ids['customer'];$stmtName=$db->prepare('SELECT full_name FROM users WHERE user_id=?');$stmtName->execute([$customer]);$before=$stmtName->fetchColumn();
$db->beginTransaction();$db->prepare("UPDATE users SET role='renting_party' WHERE user_id=?")->execute([$customer]);$a=worker('profile',0,$customer,'');fwrite($a[1][0],"GO\n");fflush($a[1][0]);usleep(150000);$db->commit();check(finish($a)===403,'Role change defeats waiting profile mutation');$stmtName->execute([$customer]);check($stmtName->fetchColumn()===$before,'Stale profile did not write');$db->prepare("UPDATE users SET role='customer' WHERE user_id=?")->execute([$customer]);
$db->beginTransaction();check(DocumentVerificationService::decide(['credential_doc_id'=>$fresh],'verified',$ids['admin'],null),'Nested review succeeds');$db->rollBack();$stmt->execute([$fresh]);check($stmt->fetch()['verification_status']==='pending','Outer transaction rollback includes review');
echo "PASS: $checks Stage 3 separate-process review/profile revocation and savepoint checks\n";
