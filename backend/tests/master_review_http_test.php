<?php
/** Apache/PHP/MariaDB smoke and existing role gates; not full acceptance. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=realpath(__DIR__.'/../..');
$f=json_decode(file_get_contents($root.'/tmp/master-review-environment.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_review_test_[a-z0-9_]+\z/',$f['database']) || $f['port']!==13307)throw new RuntimeException('Isolated review fixture required');
$checks=0;$base='http://127.0.0.1:18099';
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function req(string $path,int $status,string $cookie='',?array $body=null):array{
    global $base,$f;$headers=[];$c=curl_init($base.$path);
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
    if($body!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
    $raw=curl_exec($c);$actual=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
    check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Isolated Apache database marker');
    check($actual===$status,$path.' expected '.$status.' got '.$actual.' '.$raw);
    return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers,'raw'=>$raw];
}
req('/backend/api/auth/me',401);
$prefixes=['customer'=>'/customer','renting_party'=>'/renting-party','freelance_worker'=>'/freelancer','delivery_personnel'=>'/delivery-personnel','maintenance_tech'=>'/technician'];
foreach($f['accounts'] as $account){
    $role=$account['role'];$r=req('/backend/api/auth/login',200,'',['email'=>$account['email'],'password'=>$account['password'],'portal'=>$role]);$cookie='';
    foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: ((?:EQUIPIFY_REVIEW_SESSION|PHPSESSID)=[^;]+)/i',$h,$m)){$cookie=$m[1];check(stripos($h,'HttpOnly')!==false && stripos($h,'SameSite=Lax')!==false,'Session cookie protections');}
    check($cookie!=='','Fresh real session cookie');
    $me=req('/backend/api/auth/me',200,$cookie);check($me['data']['role']===$role,'Current real account role');
    check(in_array('Cache-Control: no-store',$me['headers'],true),'Private API response is not cacheable');
    req('/backend/api/notifications',200,$cookie);
    req('/backend/api/notifications/unread-count',200,$cookie);
    req('/backend/api'.($role==='freelance_worker'?'/freelancer/profile':'/profile'),200,$cookie);
    req('/backend/api/customer/jobs',$role==='customer'?200:403,$cookie);
    req('/backend/api/admin/users',$role==='admin'?200:403,$cookie);
    req('/backend/api/area-manager/deliveries',$role==='area_manager'?200:403,$cookie);
    foreach($prefixes as $owner=>$prefix)req('/backend/api'.$prefix.'/conversations',$role===$owner?200:403,$cookie);
    req('/backend/api/customer/wishlist',$role==='customer'?200:403,$cookie);
    req('/backend/api/customer/rentals',404,$cookie);
    foreach(['/freelancer/jobs', '/freelancer/payments', '/freelancer/invoices/1', '/freelancer/jobs/1/rating'] as $unavailable) {
        $expected=$role==='freelance_worker'?409:403;
        $result=req('/backend/api'.$unavailable,$expected,$cookie,
            str_ends_with($unavailable,'/rating')?['rating'=>5]:null);
        check(strpos($result['raw'],'Lanka Build')===false,'No generated worker data exposed');
    }
    req('/backend/api/auth/logout',200,$cookie,[]);req('/backend/api/auth/me',401,$cookie);
}
foreach(['/schema/001_create_users.sql','/tmp/master-review-environment.json','/docs/integration-admin-dev.md','/backend/tools/prepare_isolated_review.php','/.git/HEAD','/backend/config/db_config.php'] as $path)req($path,403);
$paths=[
    '/frontend/Admin/Login/index.html',
    '/frontend/Area%20Manager/Login/index.html',
    '/frontend/Customer/Login%20%26%20Register%20Page/login.html',
    '/frontend/Renting%20Party/Login%20%26%20Register%20Page/login.html',
    '/frontend/Freelance%20Worker/Login%20%26%20Register%20Page/login.html',
    '/frontend/Delivery%20Personnel/Login/index.html',
    '/frontend/Technician/Login/index.html',
];
foreach($paths as $path)req($path,200);
echo "PASS: $checks isolated Apache/seven-role/session/private-path smoke checks. Full workflow acceptance remains blocked.\n";
