<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/week8-fixture.json')),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Unsafe fixture');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))throw new RuntimeException('Wrong datadir');
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function req(string $path,int $expected,string $cookie='',?array $body=null,string $method='GET'):array{
    global $f;$headers=[];$curl=curl_init('http://127.0.0.1:18108'.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
    if($body!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body));
    $raw=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Owned HTTP server');
    check($status===$expected,$path.' expected '.$expected.' got '.$status);
    return ['raw'=>$raw,'data'=>json_decode($raw,true)['data']??null,'headers'=>$headers];
}
function api(string $path,int $expected,string $cookie='',?array $body=null,string $method='GET'):array{return req('/backend/api'.$path,$expected,$cookie,$body,$method);}
function login(string $key):string{
    $role=str_starts_with($key,'manager_')?'area_manager':$key;
    $r=api('/auth/login',200,'',['email'=>$key.'@'.($key==='manager_empty'?'week8.test':'week4.test'),'password'=>'Week4-Test-Only!42','portal'=>$role],'POST');
    foreach($r['headers'] as $header)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$header,$m))return $m[1];throw new RuntimeException('Missing cookie');
}
foreach(['/admin/dashboard','/area-manager/dashboard'] as $path)api($path,401);
foreach(['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){
    $cookie=login($role);api('/admin/dashboard',$role==='admin'?200:403,$cookie);api('/area-manager/dashboard',$role==='area_manager'?200:403,$cookie);
}
$admin=login('admin');$manager=login('area_manager');
$r=api('/admin/dashboard',200,$admin);check(in_array('Cache-Control: no-store',$r['headers'],true),'No cached aggregate response');
check($r['data']['total_users']===15 && $r['data']['open_complaints']===2,'Real Admin aggregate values');
check($r['data']['documents']['pending']===2 && $r['data']['unresolved_complaints']===4,'Distinct documents and unresolved status values');
foreach(['revenue','commission','rentals'] as $metric)check($r['data'][$metric]['value']===null && !$r['data'][$metric]['available'],'HTTP unavailable '.$metric);
check(!preg_match('/password_hash|077990|Synthetic private|@week4.test/',$r['raw']),'No private values in Admin JSON');
foreach(['from=2026-02-30','from[]=2026-12-01','from=2026-12-02&to=2026-12-01','from=2000-01-01&to=2026-12-01','area_id=2','from='.rawurlencode("2026-12-01' OR 1=1 --")] as $query)api('/admin/dashboard?'.$query,422,$admin);
$range=api('/admin/dashboard?from='.$f['today'].'&to='.$f['today'],200,$admin)['data'];check(count($range['trends']['complaints'])===1 && $range['trends']['complaints'][0]['count']===5,'HTTP daily range boundary');
check(api('/admin/dashboard?from=2000-01-01&to=2000-01-02',200,$admin)['data']['trends']['registrations'][0]['count']===0,'HTTP real zero');
$area=api('/area-manager/dashboard',200,$manager)['data'];check($area['deliveries_today']===3 && $area['active_deliveries']===2,'Area delivery aggregates');
check($area['drivers']['free_drivers']===1 && $area['vehicles']['free']===0,'Persisted staff and vehicle scenarios');
api('/area-manager/dashboard?area_id=2',422,$manager);api('/area-manager/dashboard?date=2026-12-01',422,$manager);
$foreign=login('manager_foreign');check(api('/area-manager/dashboard',200,$foreign)['data']['active_deliveries']===1,'Foreign manager sees only foreign area');
$empty=login('manager_empty');check(api('/area-manager/dashboard',200,$empty)['data']['active_deliveries']===0,'Empty area zero');
try{
    $db->prepare('UPDATE area_managers SET area_id=2 WHERE user_id=?')->execute([$f['ids']['manager_empty']]);
    check(api('/area-manager/dashboard',200,$empty)['data']['active_deliveries']===1,'Current assignment revalidated with old cookie');
    $db->prepare('UPDATE area_managers SET area_id=NULL WHERE user_id=?')->execute([$f['ids']['manager_empty']]);api('/area-manager/dashboard',409,$empty);
}finally{$db->prepare('UPDATE area_managers SET area_id=? WHERE user_id=?')->execute([$f['empty_area'],$f['ids']['manager_empty']]);}
try{$db->exec('UPDATE areas SET is_active=0 WHERE area_id=1');api('/area-manager/dashboard',409,$manager);}finally{$db->exec('UPDATE areas SET is_active=1 WHERE area_id=1');}
foreach(['admin'=>'/admin/dashboard','area_manager'=>'/area-manager/dashboard'] as $role=>$path){
    foreach(['suspended','banned','deactivated'] as $state){$cookie=login($role);try{
        $db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$f['ids'][$role]]);api($path,403,$cookie);api($path,401,$cookie);
    }finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids'][$role]]);}}
}
$admin=login('admin');$manager=login('area_manager');
api('/admin/dashboard',405,$admin,[],'POST');api('/area-manager/dashboard',405,$manager,[],'PUT');
$db->exec('RENAME TABLE credential_docs TO week8_hidden_docs');
try{$error=api('/admin/dashboard',500,$admin);check(!preg_match('/SQLSTATE|credential_docs|password|Stack trace|PDOException/',$error['raw']),'Generic database error without SQL details');check($error['data']===null,'Database error not fictional zero');}finally{$db->exec('RENAME TABLE week8_hidden_docs TO credential_docs');}
foreach(glob(__DIR__.'/../../schema/week*.sql') as $file)req('/schema/'.basename($file),403);
req('/tmp/week8-fixture.json',403);req('/backend/tools/prepare_week8_demo.php',403);
echo "PASS: $checks Week 8 real HTTP/role/revocation/area/date/zero/unavailable/privacy/failure/SQL-protection checks\n";
