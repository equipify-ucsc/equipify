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
$admin=login('admin');$owner=login('customer');$other=login('delivery_personnel');
$id=$f['complaint'];$path='/backend/api/complaints/'.$id;
req($path.'/classification',401,['severity'=>'high','priority'=>'P1','expected_version'=>3]);
foreach(['area_manager','manager_peer','manager_foreign'] as $key){
 $manager=login($key);
 foreach(['/backend/api/complaints','/backend/api/complaints/metadata',$path,$path.'/attachment'] as $url)req($url,403,null,$manager);
 req($path.'/classification',403,['severity'=>'high','priority'=>'P1','expected_version'=>3],$manager);
}
foreach([$owner,$other] as $cookie)req($path.'/classification',403,['severity'=>'high','priority'=>'P1','expected_version'=>3],$cookie);
req($path,200,null,$owner);req($path,404,null,$other);req($path.'/attachment',404,null,$other);
$meta=req('/backend/api/complaints/metadata',200,null,$admin)['data'];
check($meta['classification_supported']===true && count($meta['severities'])===4 && count($meta['priorities'])===4,'Classification metadata');
$payload=['severity'=>'high','priority'=>'P2','expected_version'=>3];
foreach([[],['severity'=>'high'],['priority'=>'P1'],['severity'=>[],'priority'=>'P1','expected_version'=>3],['severity'=>'High','priority'=>'P1','expected_version'=>3],['severity'=>'high','priority'=>'p1','expected_version'=>3],['severity'=>'high','priority'=>'P1','expected_version'=>'3'],['severity'=>'high','priority'=>'P1','expected_version'=>-1],$payload+['actor_user_id'=>999],$payload+['status'=>'resolved']] as $bad)req($path.'/classification',422,$bad,$admin);
$row=req($path.'/classification',200,$payload,$admin)['data'];check($row['severity']==='high'&&$row['priority']==='P2'&&$row['complaint_version']===4,'HTTP persistence/version');
req($path.'/classification',409,$payload,$admin);
req($path.'/status',422,['status'=>'resolved'],$admin);
req($path.'/status',409,['status'=>'resolved','expected_version'=>3],$admin);
$row=req($path.'/status',200,['status'=>'resolved','reason'=>'Synthetic public resolution','expected_version'=>4],$admin)['data'];check($row['complaint_version']===5,'Status shares version');
$row=req($path.'/classification',200,['severity'=>null,'priority'=>null,'expected_version'=>5],$admin)['data'];check($row['severity']===null&&$row['priority']===null,'HTTP unclassification');
foreach(['severity=bogus','priority=P0','severity[]=low','priority[]=P1'] as $query)req('/backend/api/complaints?'.$query,422,null,$admin);
foreach(['severity=low','priority=P1','severity=unclassified&priority=unclassified','status=resolved&category=Other&q=Week5&severity=unclassified'] as $query){
 $r=req('/backend/api/complaints?'.$query,200,null,$admin)['data'];check($r['total']>0,'Combined filters '.$query);
}
$page=req('/backend/api/complaints?sort=priority&direction=asc&per_page=2',200,null,$admin)['data'];
check(count($page['items'])===2 && $page['items'][0]['priority']==='P1','Priority pagination');
req('/backend/api/complaints?severity=low&priority=P1',200,null,$owner);
$db=getDbConnection();
// Store synthetic evidence through normal submission, then exercise owner/Admin download.
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$created=req('/backend/api/complaints',201,['against_user_id'=>$f['ids']['renting_party'],'category'=>'Other','subject'=>'Synthetic evidence','description'=>'Week5 HTTP test','attachment'=>['name'=>'../../evil.php','data'=>base64_encode($png)],'severity'=>'critical','priority'=>'P1'], $owner)['data'];
check($created['severity']===null&&$created['priority']===null,'Submitter cannot inject classification');
$e='/backend/api/complaints/'.$created['complaint_id'].'/attachment';
check(req($e,200,null,$owner)['raw']===$png,'Owner evidence bytes');check(req($e,200,null,$admin)['raw']===$png,'Admin evidence bytes');req($e,404,null,$other);req($e,403,null,login('area_manager'));
// Live actor revocation and role changes must deny mutations without changing data.
$snapshot=serialize($db->query('SELECT * FROM complaints ORDER BY complaint_id')->fetchAll());
$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$f['ids']['admin']]);
req($path.'/classification',403,['severity'=>'critical','priority'=>'P1','expected_version'=>6],$admin);
$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids']['admin']]);
req($path.'/classification',401,['severity'=>'critical','priority'=>'P1','expected_version'=>6],$admin);
check(serialize($db->query('SELECT * FROM complaints ORDER BY complaint_id')->fetchAll())===$snapshot,'Denied mutation leaves complaints unchanged');
$f['evidence_complaint']=$created['complaint_id']; file_put_contents(__DIR__.'/../../tmp/week5-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Week 5 HTTP/authorization/filter/evidence checks\n";
