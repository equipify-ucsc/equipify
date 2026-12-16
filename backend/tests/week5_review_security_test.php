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

$admin=login('admin');$owner=login('customer');$outsider=login('freelance_worker');$manager=login('area_manager');
$sql="' OR 1=1; --";
foreach([$admin,$owner,$outsider] as $cookie){
 $data=req('/backend/api/complaints?q='.rawurlencode($sql),200,null,$cookie)['data'];check($data['total']===0,'Prepared search treats SQL syntax as text');
 req('/backend/api/complaints?sort='.rawurlencode('created_at; DROP TABLE users').'&direction='.rawurlencode('asc; SELECT 1'),200,null,$cookie);
 req('/backend/api/complaints?severity='.rawurlencode($sql),422,null,$cookie);
}
$created=req('/backend/api/complaints',201,['against_user_id'=>$f['ids']['renting_party'],'category'=>'Other','subject'=>'<img src=x onerror=alert(1)>','description'=>'<script>window.reviewXss=true</script>'],$owner)['data'];$id=$created['complaint_id'];$path='/backend/api/complaints/'.$id;
check($created['subject']==='<img src=x onerror=alert(1)>'&&$created['description']==='<script>window.reviewXss=true</script>','User content stored as literal text');
req($path,404,null,$outsider);req($path.'/attachment',403,null,$manager);req($path.'/history',403,null,$owner);
foreach([['severity'=>[],'priority'=>'P1','expected_version'=>0],['severity'=>'high','priority'=>$sql,'expected_version'=>0],['severity'=>'high','priority'=>'P1','expected_version'=>0.5],['severity'=>'high','priority'=>'P1','expected_version'=>0,'actor_user_id'=>999]] as $bad)req($path.'/classification',422,$bad,$admin);
$e='/backend/api/complaints/'.$f['evidence_complaint'].'/attachment';$evidence=req($e,200,null,$owner);
check(in_array('X-Content-Type-Options: nosniff',$evidence['headers'],true),'Evidence nosniff');check(in_array('Content-Security-Policy: sandbox',$evidence['headers'],true),'Evidence sandbox');check(in_array('Cache-Control: private, no-store',$evidence['headers'],true),'Evidence private no-store');
$c=curl_init($base.$path.'/status');curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>$admin,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_POSTFIELDS=>'status=under_review&expected_version=0']);curl_exec($c);check(curl_getinfo($c,CURLINFO_RESPONSE_CODE)===415,'Form CSRF payload rejected by JSON content-type barrier');curl_close($c);
$db=getDbConnection();check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()>0,'SQL payload did not alter user table');check((int)$db->query('SELECT complaint_version FROM complaints WHERE complaint_id='.$id)->fetchColumn()===0,'Rejected mutations did not change version');
// Existing Admin user controls support deactivated operational targets; linked UI/API must agree.
$key=bin2hex(random_bytes(5));$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'renting_party','Synthetic deactivated HTTP','077'.random_int(1000000,9999999)]);$target=(int)$db->lastInsertId();
$created=req('/backend/api/complaints',201,['against_user_id'=>$target,'category'=>'Other','subject'=>'Deactivated HTTP compatibility','description'=>'Synthetic'],$owner)['data'];$path='/backend/api/complaints/'.$created['complaint_id'];req($path.'/status',200,['status'=>'under_review','expected_version'=>0],$admin);
$db->prepare("UPDATE users SET account_status='deactivated' WHERE user_id=?")->execute([$target]);$details=req($path,200,null,$admin)['data'];check($details['sanction_actions']===['suspend','ban'],'Deactivated target UI actions preserve existing policy');
req($path.'/suspend-target',200,['reason'=>'Synthetic existing policy','confirmed'=>true,'expected_version'=>1],$admin);$audit=req($path.'/sanctions',200,null,$admin)['data'];check(count($audit)===1&&$audit[0]['previous_status']==='deactivated','HTTP deactivated sanction history');
echo "PASS: $checks Prompt 7 SQL injection/content validation/evidence/CSRF checks\n";
