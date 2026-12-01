<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php'; week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic DB required.');
putenv('EQUIPIFY_DB_NAME='.$f['database']);
$checks=0; $base='http://127.0.0.1:18087';
function check(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$message);$checks++;}
function req(string $path,int $status,?array $body=null,string $cookie=''):array{
 global $base,$f;$headers=[];$c=curl_init($base.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$line)use(&$headers){$headers[]=trim($line);return strlen($line);}]);
 if($body!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
 $raw=curl_exec($c);$actual=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Isolation marker');
 check($actual===$status,"$path expected $status got $actual: $raw");
 return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers,'raw'=>$raw];
}
function login(string $key):string{
 $portal=str_starts_with($key,'manager_')?'area_manager':($key==='admin_peer'?'admin':$key);
 $r=req('/backend/api/auth/login',200,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$portal]);
 foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];
 throw new RuntimeException('Missing session');
}

require __DIR__.'/../models/ComplaintModel.php';require __DIR__.'/../models/AreaManagerModel.php';
$db=getDbConnection();$ids=$f['ids'];
$admin=login('admin');$owner=login('customer');$renting=login('renting_party');$other=login('freelance_worker');
$managers=[];foreach(['area_manager','manager_peer','manager_foreign'] as $key)$managers[$key]=login($key);
// Technician's actual area is a personnel fact, not complaint incident ownership.
$db->prepare('INSERT INTO maintenance_techs(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$ids['maintenance_tech'],$ids['area_manager'],1]);
$delivery=week4Delivery($ids['area_manager'],1);
$records=[];
foreach([['delivery_personnel','Delivery Issue',$owner,$ids['customer']],['driver_foreign','Delivery Issue',$owner,$ids['customer']],['maintenance_tech','Service Issue',$renting,$ids['renting_party']],['renting_party','Other',$owner,$ids['customer']]] as [$target,$category,$cookie,$ownerId]){
 $r=req('/backend/api/complaints',201,['against_user_id'=>$ids[$target],'category'=>$category,'subject'=>'Prompt5 ownership dependency','description'=>'Delivery #'.$delivery.'; area_id=1 is untrusted text','area_id'=>1,'delivery_id'=>$delivery],$cookie)['data'];
 $records[]=['id'=>$r['complaint_id'],'owner'=>$cookie,'owner_id'=>$ownerId];
 check(!isset($r['area_id'])&&!isset($r['delivery_id']),'Untrusted creation fields do not establish ownership');
}
// Real protected evidence, not a missing-file-only authorization check.
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$evidence=req('/backend/api/complaints',201,['against_user_id'=>$ids['delivery_personnel'],'category'=>'Delivery Issue','subject'=>'Prompt5 evidence','description'=>'Synthetic evidence','attachment'=>['name'=>'test.png','data'=>base64_encode($png)]],$owner)['data'];
$records[]=['id'=>$evidence['complaint_id'],'owner'=>$owner,'owner_id'=>$ids['customer']];
foreach($records as $record){$id=$record['id'];$path='/backend/api/complaints/'.$id;
 req($path.'/status',200,['status'=>'under_review','expected_version'=>0],$admin);
 foreach($managers as $key=>$cookie){
  check(!ComplaintModel::canView(ComplaintModel::find($id),$ids[$key],'area_manager'),'Model ignores area/personnel clues');
  foreach([$path,$path.'/attachment',$path.'/history',$path.'/sanctions'] as $url)req($url,403,null,$cookie);
  foreach(['classification','status','resolve','dismiss','escalate','suspend-target','ban-target'] as $action){$payload=$action==='classification'?['severity'=>'high','priority'=>'P1','expected_version'=>1]:($action==='status'?['status'=>'resolved','reason'=>'Denied','expected_version'=>1]:['reason'=>'Denied','expected_version'=>1]);if(str_contains($action,'target'))$payload['confirmed']=true;req($path.'/'.$action,403,$payload,$cookie);}
 }
 req($path,200,null,$record['owner']);req($path,200,null,$admin);req($path,404,null,$other);req($path.'/history',403,null,$record['owner']);
}
foreach($managers as $cookie)foreach(['','?area_id=1','?area_id=2','?category=Delivery+Issue&status=open','?category=Service+Issue&sort=priority&direction=asc&page=2&per_page=1','?area_id[]=1&delivery_id='.$delivery] as $query)req('/backend/api/complaints'.$query,403,null,$cookie);
foreach($managers as $cookie){req('/backend/api/complaints/metadata',403,null,$cookie);req('/backend/api/complaints/targets',403,null,$cookie);}
$id=$evidence['complaint_id'];check(req('/backend/api/complaints/'.$id.'/attachment',200,null,$owner)['raw']===$png,'Owner evidence remains accessible');check(req('/backend/api/complaints/'.$id.'/attachment',200,null,$admin)['raw']===$png,'Admin evidence remains accessible');
// Test area changes with a new manager with no fleet, through the existing assignment model.
$key='manager_scope_'.bin2hex(random_bytes(4));$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'area_manager','Synthetic ownership dependency','077'.random_int(1000000,9999999)]);$managerId=(int)$db->lastInsertId();AreaManagerModel::insert($managerId,$ids['admin']);
$cookie=login($key);
foreach([null,1,2,null] as $area){AreaManagerModel::assignArea($managerId,$area);req('/backend/api/complaints',403,null,$cookie);req('/backend/api/complaints/'.$id,403,null,$cookie);}
// Hold a reassignment uncommitted while HTTP authorization runs: it must not wait for or infer area access.
$db->beginTransaction();$db->prepare('UPDATE area_managers SET area_id=1 WHERE user_id=?')->execute([$managerId]);
try{req('/backend/api/complaints/'.$id.'/attachment',403,null,$cookie);req('/backend/api/complaints/'.$id.'/history',403,null,$cookie);}finally{$db->rollBack();}
$db->prepare('UPDATE areas SET is_active=0 WHERE area_id=2')->execute();try{req('/backend/api/complaints',403,null,$managers['manager_foreign']);}finally{$db->exec('UPDATE areas SET is_active=1 WHERE area_id=2');}
foreach(['suspended','banned'] as $status){$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$managerId]);req('/backend/api/complaints',403,null,$cookie);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$managerId]);$cookie=login($key);}
// Neither concurrent area assignments nor denied actions changed complaint state/version.
foreach($records as $r)check((int)ComplaintModel::find($r['id'])['complaint_version']===1&&ComplaintModel::find($r['id'])['status']==='under_review','Denied manager writes did not mutate');
$f['area_dependency_manager']=$key;
file_put_contents(__DIR__.'/../../tmp/week5-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Prompt 5 fail-closed ownership/security/area-change checks\n";
