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

$admin=login('admin');$owner=login('customer');$other=login('delivery_personnel');$manager=login('area_manager');
$created=req('/backend/api/complaints',201,['against_user_id'=>$f['ids']['renting_party'],'category'=>'Other','subject'=>'Prompt3 HTTP','description'=>'Synthetic investigation'],$owner)['data'];
$id=$created['complaint_id'];$path='/backend/api/complaints/'.$id;
foreach(['resolve','dismiss','escalate'] as $action){
 req($path.'/'.$action,401,['reason'=>'Reason','expected_version'=>0]);
 foreach([$owner,$other,$manager] as $cookie)req($path.'/'.$action,403,['reason'=>'Reason','expected_version'=>0],$cookie);
 req($path.'/'.$action,422,['reason'=>'Reason','expected_version'=>0],$admin);
}
req($path.'/history',403,null,$owner);req($path.'/history',404,null,$other);req($path.'/history',403,null,$manager);req($path.'/history',401);
req($path.'/status',200,['status'=>'under_review','expected_version'=>0],$admin);
foreach([[],['reason'=>''],['reason'=>[],'expected_version'=>1],['reason'=>'Reason','expected_version'=>'1'],['reason'=>'Reason','expected_version'=>1,'actor_user_id'=>999]] as $bad)req($path.'/escalate',422,$bad,$admin);
req($path.'/escalate',200,['reason'=>'PRIVATE investigation <script>secret</script>','expected_version'=>1],$admin);
$private=req($path,200,null,$admin)['data'];check($private['escalation_reason']==='PRIVATE investigation <script>secret</script>','Admin private reason');
$public=req($path,200,null,$owner);check(!str_contains($public['raw'],'PRIVATE') && !isset($public['data']['escalated_by']),'Owner private fields omitted');
$ownerList=req('/backend/api/complaints?status=escalated&q=Prompt3+HTTP',200,null,$owner);
check(!str_contains($ownerList['raw'],'PRIVATE') && !str_contains($ownerList['raw'],'escalated_by'),'Owner list privacy');
$queue=req('/backend/api/complaints?status=escalated&q=Prompt3+HTTP&per_page=1&sort=complaint_id&direction=desc',200,null,$admin)['data'];check($queue['total']===1 && $queue['items'][0]['complaint_id']===$id,'Escalation queue');
req($path.'/resolve',409,['reason'=>'Public resolution','expected_version'=>1],$admin);
req($path.'/resolve',200,['reason'=>'Public resolution <b>plain text</b>','expected_version'=>2],$admin);
req($path.'/resolve',409,['reason'=>'Duplicate','expected_version'=>2],$admin);
req($path.'/status',422,['status'=>'under_review','expected_version'=>3],$admin);
$public=req($path,200,null,$owner);check($public['data']['resolution_outcome']==='Public resolution <b>plain text</b>' && !str_contains($public['raw'],'PRIVATE'),'Public outcome without private investigation');
$history=req($path.'/history',200,null,$admin)['data'];check(count($history)===3 && array_column($history,'new_status')===['under_review','escalated','resolved'],'Chronological full history');
check($history[1]['workflow_reason']==='PRIVATE investigation <script>secret</script>','Confidential audit retained');
$created=req('/backend/api/complaints',201,['against_user_id'=>$f['ids']['renting_party'],'category'=>'Other','subject'=>'Prompt3 dismissal HTTP','description'=>'Synthetic dismissal'],$owner)['data'];$path='/backend/api/complaints/'.$created['complaint_id'];
req($path.'/status',200,['status'=>'under_review','expected_version'=>0],$admin);
req($path.'/dismiss',200,['reason'=>'PRIVATE dismissal','expected_version'=>1],$admin);
$public=req($path,200,null,$owner);check($public['data']['status']==='dismissed' && !str_contains($public['raw'],'PRIVATE'),'Dismissal public status only');
echo "PASS: $checks Prompt 3 HTTP workflow/history/privacy checks\n";
