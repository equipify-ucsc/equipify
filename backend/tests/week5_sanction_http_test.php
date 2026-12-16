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

$admin=login('admin');$owner=login('customer');$manager=login('area_manager');$other=login('delivery_personnel');$db=getDbConnection();
$key='sanction_http_'.bin2hex(random_bytes(5));
$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'renting_party','Synthetic HTTP sanction','077'.random_int(1000000,9999999)]);$target=(int)$db->lastInsertId();
$login=req('/backend/api/auth/login',200,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>'renting_party']);$targetCookie='';foreach($login['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))$targetCookie=$m[1];
$created=req('/backend/api/complaints',201,['against_user_id'=>$target,'category'=>'Other','subject'=>'Prompt4 HTTP','description'=>'Synthetic sanction'],$owner)['data'];$id=$created['complaint_id'];$path='/backend/api/complaints/'.$id;
$payload=['reason'=>'PRIVATE sanction <script>secret</script>','confirmed'=>true,'expected_version'=>0];
foreach(['suspend-target','ban-target'] as $action){req($path.'/'.$action,401,$payload);foreach([$owner,$manager,$other] as $cookie)req($path.'/'.$action,403,$payload,$cookie);req($path.'/'.$action,422,$payload,$admin);}
foreach([$owner,$manager,$other] as $cookie){req($path.'/sanctions',403,null,$cookie);req('/backend/api/admin/users/'.$target.'/sanctions',403,null,$cookie);}
req($path.'/status',200,['status'=>'under_review','expected_version'=>0],$admin);$payload['expected_version']=1;
foreach([[],['reason'=>'Reason','expected_version'=>1],['reason'=>'Reason','confirmed'=>'true','expected_version'=>1],['reason'=>[],'confirmed'=>true,'expected_version'=>1],['reason'=>'','confirmed'=>true,'expected_version'=>1],['reason'=>str_repeat('x',256),'confirmed'=>true,'expected_version'=>1],['reason'=>'Reason','confirmed'=>true,'expected_version'=>'1'],$payload+['target_user_id'=>$f['ids']['customer']],$payload+['actor_id'=>99]] as $bad)req($path.'/suspend-target',422,$bad,$admin);
$row=req($path.'/suspend-target',200,$payload,$admin)['data'];check($row['target_account_status']==='suspended'&&$row['status']==='under_review'&&$row['complaint_version']===2,'Suspension independent version');
req('/backend/api/complaints',403,null,$targetCookie);req('/backend/api/auth/me',401,null,$targetCookie);
req($path.'/suspend-target',409,$payload,$admin);$payload['expected_version']=2;
req($path.'/suspend-target',200,$payload,$admin);$history=req($path.'/sanctions',200,null,$admin)['data'];check(count($history)===1&&$history[0]['reason']===$payload['reason'],'Duplicate no audit');
$ownerDetail=req($path,200,null,$owner);check(!str_contains($ownerDetail['raw'],'PRIVATE')&&!isset($ownerDetail['data']['target_account_status'])&&!isset($ownerDetail['data']['sanction_actions']),'Owner sanction privacy');
$payload['reason']='PRIVATE ban';$row=req($path.'/ban-target',200,$payload,$admin)['data'];check($row['target_account_status']==='banned'&&$row['complaint_version']===3&&$row['sanction_actions']===[],'Ban hides actions');
$payload['expected_version']=3;req($path.'/suspend-target',409,$payload,$admin);
$history=req($path.'/sanctions',200,null,$admin)['data'];check(count($history)===2&&$history[1]['previous_status']==='suspended'&&$history[1]['new_status']==='banned','History statuses');
$actions=req($path.'/history',200,null,$admin)['data'];check(count($actions)===3&&$actions[2]['sanction_id']===$history[1]['sanction_id'],'Complaint audit association');
req('/backend/api/auth/login',403,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>'renting_party']);
$standalone=req('/backend/api/admin/users/'.$f['ids']['driver_two'].'/suspend',200,['reason'=>'Standalone synthetic','actor_id'=>999],$admin)['data'];check((int)$standalone['status_changed_by']===$f['ids']['admin'],'Existing trusted actor');
$standaloneHistory=req('/backend/api/admin/users/'.$f['ids']['driver_two'].'/sanctions',200,null,$admin)['data'];check(count($standaloneHistory)===1&&$standaloneHistory[0]['complaint_id']===null,'Standalone unlinked history');
req('/backend/api/admin/users/'.$f['ids']['driver_two'].'/suspend',200,['reason'=>'Repeated standalone'],$admin);check(count(req('/backend/api/admin/users/'.$f['ids']['driver_two'].'/sanctions',200,null,$admin)['data'])===1,'Standalone no duplicate');
foreach(['suspended','banned'] as $state){$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$f['ids']['admin']]);req($path.'/ban-target',403,$payload,$admin);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids']['admin']]);$admin=login('admin');}
echo "PASS: $checks Prompt 4 HTTP authorization/privacy/session checks\n";
