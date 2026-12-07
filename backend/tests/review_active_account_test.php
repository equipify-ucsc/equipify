<?php
/** Existing-session account-state checks, isolated synthetic users only. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/master_review_http_test.php';
$pdo=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$f['database'],'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$paths=['admin'=>'/admin/catalogue','area_manager'=>'/area-manager/deliveries','customer'=>'/customer/wishlist','renting_party'=>'/renting-party/equipment','freelance_worker'=>'/freelancer/jobs','delivery_personnel'=>'/delivery-personnel/conversations','maintenance_tech'=>'/technician/conversations'];
function loginReview(array $a):string{
    $r=req('/backend/api/auth/login',200,'',['email'=>$a['email'],'password'=>$a['password'],'portal'=>$a['role']]);
    $cookie='';
    foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (EQUIPIFY_REVIEW_SESSION=[^;]+)/i',$h,$m))$cookie=$m[1];
    if($cookie==='')throw new RuntimeException('Missing test session');
    return $cookie;
}
foreach($f['accounts'] as $account){
    $id=(int)$f['ids'][$account['role']];$path='/backend/api'.$paths[$account['role']];
    foreach(['suspended','banned','deactivated'] as $state){
        $cookie=loginReview($account);
        try{
            $pdo->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$id]);
            req($path,403,$cookie);
        }finally{$pdo->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$id]);}
        req($path,401,$cookie);
    }
    $cookie=loginReview($account);
    try{
        $pdo->prepare('UPDATE users SET role=? WHERE user_id=?')->execute([$account['role']==='customer'?'renting_party':'customer',$id]);
        req($path,401,$cookie);
    }finally{$pdo->prepare('UPDATE users SET role=? WHERE user_id=?')->execute([$account['role'],$id]);}
    req($path,401,$cookie);
}
echo "PASS: $checks combined seven-role account-state/session-revocation checks.\n";
