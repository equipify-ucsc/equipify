<?php
/** Stage 2 additions: real five-role submission, list/profile compatibility,
 * and session revocation. Requires this run's fresh guarded fixture and server.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/week4_fixture.php'; week4Safety();
$fixture = json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'), true, 512, JSON_THROW_ON_ERROR);
$server = json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage2-server.json'), true, 512, JSON_THROW_ON_ERROR);
$owned = json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage2-db.json'), true, 512, JSON_THROW_ON_ERROR);
if (!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/', $fixture['database'])
    || $fixture['database'] !== $server['database'] || !$owned['owned']) throw new RuntimeException('Owned fresh fixture required.');
putenv('EQUIPIFY_DB_NAME='.$fixture['database']);
require __DIR__.'/../models/UserModel.php';
require __DIR__.'/../models/ComplaintModel.php';
$db = getDbConnection();
if (rtrim(str_replace('\\','/', $db->query('SELECT @@datadir')->fetchColumn()), '/')
    !== rtrim(str_replace('\\','/', $owned['datadir']), '/')) throw new RuntimeException('Wrong test datadir.');
$checks = 0; $base = 'http://127.0.0.1:18087';
function check(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); $checks++; }
function request(string $path, int $status, ?array $body=null, string $cookie=''): array {
    global $base,$fixture;
    $headers=[];$c=curl_init($base.'/backend/api'.$path);
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>$cookie,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$line)use(&$headers){$headers[]=trim($line);return strlen($line);}]);
    if ($body !== null) curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
    $raw=curl_exec($c);$actual=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
    check(in_array('X-Equipify-Test-Database: '.$fixture['database'],$headers,true),'Fixture marker');
    check(in_array('X-Equipify-Test-Scope: integration-stage2-focused',$headers,true),'Focused router marker');
    check($actual===$status,$path.' expected '.$status.' got '.$actual.': '.$raw);
    return ['body'=>json_decode($raw,true),'raw'=>$raw,'headers'=>$headers];
}
$accounts=[];
foreach (array_merge(array_keys(ComplaintModel::TARGET_ROLES),['admin']) as $role) {
    $key='stage2_'.bin2hex(random_bytes(6));
    $id=UserModel::insert(['email'=>$key.'@example.test','password_hash'=>password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),
        'role'=>$role,'full_name'=>'Stage 2 <literal> '.$role,'phone'=>'077'.random_int(1000000,9999999),'address_line'=>null,'district'=>'Colombo']);
    $accounts[$role]=['user_id'=>$id,'email'=>$key.'@example.test','role'=>$role];
    if ($role==='admin') $db->prepare('INSERT INTO admins(user_id) VALUES(?)')->execute([$id]);
}
$rp=$accounts['renting_party']['user_id'];
$db->prepare('INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')
    ->execute([$rp,'Stage 2 real business','S2-'.bin2hex(random_bytes(8)),'Synthetic address','Colombo']);
function login(string $role): string {
    global $accounts;
    $res=request('/auth/login',200,['email'=>$accounts[$role]['email'],'password'=>'Week4-Test-Only!42','portal'=>$role]);
    foreach($res['headers'] as $h) if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m)) return $m[1];
    throw new RuntimeException('Missing cookie.');
}
$admin=login('admin');
$listed=request('/admin/users',200,null,$admin)['body']['data'];
check(array_is_list($listed),'Legacy user-list array envelope');
foreach($listed as $user) check(in_array($user['role'],UserModel::OPERATIONAL_ROLES,true),'No privileged list targets');
$byId=array_column($listed,null,'user_id');
check($byId[$rp]['business_name']==='Stage 2 real business' && isset($byId[$rp]['created_at']),'Incoming business/list metadata');
check(!isset($byId[$rp]['password_hash']),'No password hash in list');
check(!method_exists(UserModel::class,'setAccountStatus'),'No direct status mutation bypass');
request('/admin/users/'.$rp.'/status',404,['status'=>'active'],$admin);
foreach(['findAccount','profilePhotoPath','setProfilePhoto'] as $method) check(method_exists(UserModel::class,$method),'Incoming profile method '.$method);
check(UserModel::findAccount($rp)['email']===$accounts['renting_party']['email'],'Real profile read');
UserModel::setProfilePhoto($rp,'profile-photos/'.str_repeat('a',32).'.png');
check(UserModel::profilePhotoPath($rp)==='profile-photos/'.str_repeat('a',32).'.png','Photo path round trip');
UserModel::setProfilePhoto($rp,null);check(UserModel::profilePhotoPath($rp)===null,'Photo clear');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
foreach(ComplaintModel::TARGET_ROLES as $role=>$targets) {
    $cookie=login($role);$target=$accounts[$targets[0]]['user_id'];
    $payload=['against_user_id'=>$target,'category'=>'Other','subject'=>'Stage 2 role '.$role,'description'=>'Literal <script>text</script>',
        'attachment'=>['name'=>'synthetic.png','data'=>base64_encode($png)]];
    $created=request('/complaints',201,$payload,$cookie)['body']['data'];$id=$created['complaint_id'];
    check((int)$created['against_user_id']===$target && $created['severity']===null && $created['priority']===null,'Real target and unclassified '.$role);
    $stmt=$db->prepare('SELECT complainant_id FROM complaints WHERE complaint_id=?');$stmt->execute([$id]);
    check((int)$stmt->fetchColumn()===$accounts[$role]['user_id'],'MySQL persisted owner '.$role);
    check(request('/complaints/'.$id.'/attachment',200,null,$cookie)['raw']===$png,'Owner evidence '.$role);
    request('/complaints/'.$id.'/history',403,null,$cookie);
    $bad=$payload;$bad['against_user_id']=$accounts[$role]['user_id'];request('/complaints',422,$bad,$cookie);
    $bad['against_user_id']=$accounts['admin']['user_id'];request('/complaints',422,$bad,$cookie);
    foreach(['suspended','banned','deactivated'] as $state) {
        $cookie=login($role);
        $db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$accounts[$role]['user_id']]);
        request('/complaints',403,null,$cookie);
        $db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$accounts[$role]['user_id']]);
        request('/complaints',401,null,$cookie);
    }
}
// Cached Admin privilege cannot survive a role change or a revoked account.
$id=$accounts['admin']['user_id'];
$db->prepare("UPDATE users SET role='customer' WHERE user_id=?")->execute([$id]);
request('/admin/users',401,null,$admin);
$db->prepare("UPDATE users SET role='admin' WHERE user_id=?")->execute([$id]);
$admin=login('admin');$db->prepare("UPDATE users SET account_status='deactivated' WHERE user_id=?")->execute([$id]);
request('/admin/users',403,null,$admin);
echo "PASS: $checks Stage 2 profile/list/five-role submission/evidence/session checks\n";
