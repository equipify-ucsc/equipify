<?php
/** Persisted seven-role security matrix and Peiris workflow cases on an owned fixture. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/week9-fixture.json')),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Unsafe fixture');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))throw new RuntimeException('Wrong datadir');
$checks=0;$cases=[];$routes=json_decode(shell_exec('"'.PHP_BINARY.'" "'.__DIR__.'/week9_routes.php"'),true,512,JSON_THROW_ON_ERROR);
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function req(string $method,string $path,string $cookie='',?array $body=null,?string $raw=null,string $type='application/json'):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:'.$f['http_port'].$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: '.$type],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($raw!==null || $body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,$raw??json_encode($body,JSON_THROW_ON_ERROR));
 $data=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$error=curl_error($c);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Owned fixture marker '.$error);
 return ['status'=>$status,'data'=>json_decode($data,true)['data']??null,'raw'=>$data,'headers'=>$headers];
}
function api(string $method,string $path,int $expected,string $cookie='',?array $body=null):array{
 $r=req($method,'/backend/api'.$path,$cookie,$body);check($r['status']===$expected,"$method $path expected $expected got ".$r['status'].' '.$r['raw']);return $r;
}
function login(string $role):string{
 $r=api('POST','/auth/login',200,'',['email'=>$role.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);
 foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('Missing cookie');
}
// Direct synthetic sessions isolate route authorization from login coverage.
// Only this owned database's private tmp session directory is used.
function sessionFor(string $key):string{
 global $f;$role=str_starts_with($key,'customer_')?'customer':($key==='worker_two'?'freelance_worker':$key);
 $id='w9'.bin2hex(random_bytes(16));$dir=__DIR__.'/../../tmp/week4-sessions/'.$f['database'];
 if(!is_dir($dir))mkdir($dir,0700,true);
 file_put_contents($dir.'/sess_'.$id,'user_id|i:'.$f['ids'][$key].';role|s:'.strlen($role).':"'.$role.'";');return 'PHPSESSID='.$id;
}
$roles=['customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech','area_manager','admin'];$cookies=[];
foreach($roles as $role){$cookies[$role]=login($role);check(api('GET','/auth/me',200,$cookies[$role])['data']['role']===$role,'Real login role '.$role);}
$gateCount=0;
foreach($routes as $route){
 $path=preg_replace('/\{\w+\}/','999999999',$route['path']);
 $r=req('TRACE','/backend/api'.$path);check($r['status']===405,'Method restriction '.$route['path']);
 if($route['roles']===null)continue;
 api($route['method'],$path,401,'',[]);
 foreach($roles as $role)if(!in_array($role,$route['roles'],true)){api($route['method'],$path,403,$cookies[$role],[]);$gateCount++;}
 foreach($route['roles'] as $role){
  foreach(['suspended','banned','deactivated'] as $state){
   try{$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$f['ids'][$role]]);
    api($route['method'],$path,403,sessionFor($role),[]);
   }finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids'][$role]]);}
  }
  if(str_contains($route['path'],'{')){
   $invalid=preg_replace('/\{\w+\}/','invalid',$route['path']);$r=req($route['method'],'/backend/api'.$invalid,$cookies[$role],[]);
   check(in_array($r['status'],[400,403,404,409,422],true),'Invalid identifier denied '.$route['path'].' got '.$r['status']);
  }
 }
}
$customer=$cookies['customer'];$worker=$cookies['freelance_worker'];$peer=sessionFor('customer_two');$worker2=sessionFor('worker_two');
$jobInput=['title'=>'Synthetic <img src=x onerror=alert(1)> job','equipment'=>'Synthetic excavator','description'=>'<script>window.W9_XSS=1</script>',
 'district'=>'Colombo','site'=>'Synthetic site','start_date'=>date('Y-m-d',strtotime('+10 days')),'end_date'=>date('Y-m-d',strtotime('+12 days')),'budget_lkr'=>'12000.00','publish'=>true,'customer_id'=>$f['ids']['customer_two']];
$job=api('POST','/customer/jobs',201,$customer,$jobInput)['data'];$id=$job['job_id'];
check((int)$db->query('SELECT customer_id FROM jobs WHERE job_id='.$id)->fetchColumn()===$f['ids']['customer'],'W9-J01 mass assignment ignored; owner session');
api('GET','/customer/jobs/'.$id,404,$peer);api('PUT','/customer/jobs/'.$id,404,$peer,$jobInput);api('DELETE','/customer/jobs/'.$id,404,$peer);
api('POST','/customer/jobs/'.$id.'/publish',404,$peer,[]);api('GET','/customer/jobs/'.$id.'/bids',404,$peer);api('POST','/customer/jobs/'.$id.'/hire',404,$peer,['bid_id'=>1]);api('POST','/customer/jobs/'.$id.'/complete',404,$peer,[]);
$bid=api('POST','/freelancer/bids',201,$worker,['offer_id'=>$id,'bid_amount_lkr'=>'11000.00','message'=>'<img src=x onerror=alert(1)>','worker_id'=>$f['ids']['worker_two']])['data'];
check((int)$db->query('SELECT worker_id FROM job_bids WHERE bid_id='.$bid['bid_id'])->fetchColumn()===$f['ids']['freelance_worker'],'W9-J02 bidder identity session-only');
api('POST','/freelancer/bids',409,$worker,['offer_id'=>$id,'bid_amount_lkr'=>'11000.00']);
api('PUT','/customer/jobs/'.$id,409,$customer,$jobInput);
$other=api('POST','/freelancer/bids',201,$worker2,['offer_id'=>$id,'bid_amount_lkr'=>'10000.00'])['data'];
api('POST','/customer/jobs/'.$id.'/hire',200,$customer,['bid_id'=>$bid['bid_id']]);
check($db->query('SELECT status FROM job_bids WHERE bid_id='.$bid['bid_id'])->fetchColumn()==='won' && $db->query('SELECT status FROM job_bids WHERE bid_id='.$other['bid_id'])->fetchColumn()==='lost','W9-J03 atomic winner/loser persistence');
api('POST','/customer/jobs/'.$id.'/hire',409,$customer,['bid_id'=>$other['bid_id']]);
api('POST','/customer/jobs/'.$id.'/complete',200,$customer,[]);api('POST','/customer/jobs/'.$id.'/complete',409,$customer,[]);
$fresh=api('GET','/customer/jobs/'.$id,200,login('customer'))['data'];check($fresh['status']==='completed' && $fresh['description']===$jobInput['description'],'W9-J04 independent session persistence and literal server string');
api('POST','/freelancer/bids',422,$worker,['offer_id'=>0,'bid_amount_lkr'=>-1]);
foreach(['/freelancer/jobs','/freelancer/payments','/freelancer/invoices/1'] as $path)api('GET',$path,409,$worker);
api('POST','/freelancer/jobs/1/rating',409,$worker,['rating'=>5]);
$dashboard=api('GET','/freelancer/dashboard',200,$worker)['data'];check($dashboard['stats']['month_earnings']===null && $dashboard['stats']['active_jobs']===null && $dashboard['earnings_chart']===[],'W9-F01 no simulated finance or history');
// Session fixation and expired-session rejection use actual login/logout.
$old=sessionFor('customer');$r=req('POST','/backend/api/auth/login',$old,['email'=>'customer@week4.test','password'=>'Week4-Test-Only!42','portal'=>'customer']);
check($r['status']===200 && !in_array('Set-Cookie: '.$old,$r['headers'],true),'Login accepted');
$new='';foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))$new=$m[1];check($new!=='' && $new!==$old,'W9-S01 login regenerates session ID');api('GET','/auth/me',401,$old);
api('POST','/auth/logout',200,$new,[]);api('GET','/auth/me',401,$new);
$r=req('POST','/backend/api/customer/jobs',$customer,null,'publish=true','application/x-www-form-urlencoded');check($r['status']===415,'W9-S02 form CSRF blocked');
$r=req('POST','/backend/api/customer/jobs',$customer,null,'{');check($r['status']===400,'Malformed JSON rejected');
$r=api('GET','/customer/jobs?sort='.rawurlencode("' OR 1=1 --"),200,$customer);check(!str_contains($r['raw'],'password_hash'),'W9-S03 no password disclosure');
file_put_contents(__DIR__.'/../../tmp/week9-http-results.json',json_encode(['checks'=>$checks,'registered_routes'=>count($routes),'wrong_role_checks'=>$gateCount,'database'=>$f['database']],JSON_PRETTY_PRINT));
echo "PASS: $checks Week 9 actual HTTP/security/role-state/identifier/job/bid/persistence/session/unavailable checks across ".count($routes)." registered routes ($gateCount wrong-role requests)\n";
