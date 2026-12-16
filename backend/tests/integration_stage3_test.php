<?php
/** New synthetic Stage 3 fixtures only. No production DB, SMTP or application fallback. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
require __DIR__.'/../models/UserModel.php';
require __DIR__.'/../models/FreelanceWorkerModel.php';
require __DIR__.'/../core/Upload.php';
require __DIR__.'/../services/DocumentVerificationService.php';
require __DIR__.'/../services/ProfileMutationService.php';
$meta=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage3-db.json'),true,512,JSON_THROW_ON_ERROR);
$server=new PDO('mysql:host=127.0.0.1;port=13307;charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!$meta['owned'] || rtrim(str_replace('\\','/',$server->query('SELECT @@datadir')->fetchColumn()),'/')!==rtrim(str_replace('\\','/',$meta['datadir']),'/'))throw new RuntimeException('Wrong isolated instance');
if(($argv[1]??'')==='--setup'){
 $f=week4Fixture();$db=getDbConnection();$ids=$f['ids'];
 $db->prepare('INSERT INTO customers(user_id,company_name,billing_address) VALUES(?,?,?)')->execute([$ids['customer'],'Synthetic customer','Synthetic address']);
 $db->prepare('INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')->execute([$ids['renting_party'],'Synthetic business','STAGE3','Synthetic address','Colombo']);
 $db->prepare('INSERT INTO freelance_workers(user_id) VALUES(?)')->execute([$ids['freelance_worker']]);
 $db->prepare('INSERT INTO maintenance_techs(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$ids['maintenance_tech'],$ids['area_manager'],1]);
 $db->prepare('UPDATE users SET district=? WHERE user_id IN (?,?,?,?,?,?,?)')->execute(['Colombo',$ids['admin'],$ids['area_manager'],$ids['customer'],$ids['renting_party'],$ids['freelance_worker'],$ids['delivery_personnel'],$ids['maintenance_tech']]);
 $ids['admin_peer']=UserModel::insert(['email'=>'peer@stage3.test','password_hash'=>password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'role'=>'admin','full_name'=>'Stage 3 peer','phone'=>'0778888877','address_line'=>null,'district'=>null]);
 $db->prepare('INSERT INTO admins(user_id) VALUES(?)')->execute([$ids['admin_peer']]);$f['ids']=$ids;
 file_put_contents(__DIR__.'/../../tmp/integration-stage3-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
 echo 'SETUP '.$f['database']."\n";exit;
}
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage3-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();$ids=$f['ids'];$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$label);$checks++;}
function req(string $method,string $path,int $expected,?array $body=null,string $cookie=''):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:18088'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'DB marker');check($status===$expected,$path.' expected '.$expected.' got '.$status.': '.$raw);
 return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers,'raw'=>$raw];
}
function api(string $method,string $path,int $status,?array $body=null,string $cookie=''):array{return req($method,'/backend/api'.$path,$status,$body,$cookie);}
function login(string $role):string{
 $email=$role==='admin_peer'?'peer@stage3.test':$role.'@week4.test';$portal=$role==='admin_peer'?'admin':$role;
 $r=api('POST','/auth/login',200,['email'=>$email,'password'=>'Week4-Test-Only!42','portal'=>$portal]);
 foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('Missing cookie');
}
$roles=['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'];$cookies=[];$payloads=[];
foreach($roles as $i=>$role){
 $path=$role==='freelance_worker'?'/freelancer/profile':'/profile';
 api('GET',$path,401);$cookie=login($role);$cookies[$role]=$cookie;
 $before=UserModel::findAccount($ids[$role]);$profile=api('GET',$path,200,null,$cookie)['data'];check((int)$profile['user_id']===$ids[$role],'Own profile '.$role);
 $in=['full_name'=>'Stage 3 updated <literal> '.$role,'phone'=>'077777770'.$i,'user_id'=>$ids['admin_peer'],'role'=>'admin','account_status'=>'banned','area_id'=>2,'verification_status'=>'verified','email'=>'attacker@example.test'];
 if(in_array($role,['customer','renting_party','freelance_worker'],true))$in['district']='Galle';
 if(in_array($role,['customer','freelance_worker','delivery_personnel','maintenance_tech'],true))$in['address_line']='Stage 3 address';
 if(in_array($role,['freelance_worker','delivery_personnel','maintenance_tech'],true))$in['nic_number']='19900000000'.$i;
 if($role==='customer')$in['company_name']='Stage 3 company';
 if($role==='renting_party')$in+=['business_name'=>'Stage 3 business','business_address'=>'Stage 3 business address','description'=>'Description'];
 if(in_array($role,['freelance_worker','maintenance_tech'],true))$in+=['bio'=>'Real saved bio','years_experience'=>3];
 if($role==='freelance_worker')$in['availability_status']='available';
 if($role==='maintenance_tech')$in['specialization']='Display text only';
 $payloads[$role]=$in;api('PUT',$path,200,$in,$cookie);$after=UserModel::findAccount($ids[$role]);
 check($after['full_name']===$in['full_name']&&$after['role']===$role&&$after['account_status']==='active'&&$after['email']===$before['email'],'Editable and immutable fields '.$role);
 check(UserModel::findAccount($ids['admin_peer'])['full_name']==='Stage 3 peer','Forged cross-account ID ignored');
 foreach(['suspended','banned','deactivated'] as $state){$cookie=login($role);$writeCookie=login($role);$photoCookie=login($role);$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$ids[$role]]);api('GET',$path,403,null,$cookie);api('PUT',$path,403,$in,$writeCookie);api('POST','/profile/photo',403,[],$photoCookie);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids[$role]]);api('GET',$path,401,null,$cookie);}
 $cookies[$role]=login($role);
}
check((int)api('GET','/profile',200,null,$cookies['area_manager'])['data']['area_id']===1,'Assigned area not overwritten by district/forged area');
api('PUT','/profile',403,$payloads['admin'],$cookies['freelance_worker']);
$dup=$payloads['customer'];$dup['phone']=$payloads['admin']['phone'];api('PUT','/profile',422,$dup,$cookies['customer']);
$dup=$payloads['delivery_personnel'];$dup['nic_number']=$payloads['maintenance_tech']['nic_number'];api('PUT','/profile',422,$dup,$cookies['delivery_personnel']);
foreach(['customer'=>'customers','freelance_worker'=>'freelance_workers'] as $role=>$table){
 $before=UserModel::findAccount($ids[$role]);$db->exec("CREATE TRIGGER stage3_fail_profile BEFORE UPDATE ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
 $in=$payloads[$role];$in['full_name']='Must rollback';api('PUT',$role==='customer'?'/profile':'/freelancer/profile',500,$in,$cookies[$role]);
 check(UserModel::findAccount($ids[$role])===$before,'Atomic base/subtype rollback '.$role);$db->exec('DROP TRIGGER stage3_fail_profile');
}
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$photo=['photo'=>['name'=>'untrusted.php','data'=>base64_encode($png)]];
foreach($roles as $role){
 $c=$cookies[$role];api('POST','/profile/photo',200,$photo,$c);
 check(api('GET','/profile/photo',200,null,$c)['raw']===$png,'Protected own photo '.$role);
 api('POST','/profile/photo',422,['photo'=>['data'=>base64_encode('<svg onload=alert(1)>')]],$c);
}
$path=UserModel::profilePhotoPath($ids['customer']);req('GET','/backend/storage/'.$path,403);
$old=UserModel::profilePhotoPath($ids['customer']);$files=glob(__DIR__.'/../storage/profile-photos/*');
$db->exec("CREATE TRIGGER stage3_photo_failure BEFORE UPDATE ON users FOR EACH ROW BEGIN IF NOT(OLD.profile_photo_url <=> NEW.profile_photo_url) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic photo failure'; END IF; END");
api('POST','/profile/photo',500,$photo,$cookies['customer']);check(UserModel::profilePhotoPath($ids['customer'])===$old&&glob(__DIR__.'/../storage/profile-photos/*')===$files,'Failed replacement removes new file and preserves old');$db->exec('DROP TRIGGER stage3_photo_failure');
api('DELETE','/profile/photo',200,[],$cookies['customer']);api('GET','/profile/photo',404,null,$cookies['customer']);check(is_file(__DIR__.'/../storage/'.UserModel::profilePhotoPath($ids['admin'])),'Other user photo survives deletion');
api('POST','/profile/photo',422,['photo'=>['data'=>str_repeat('A',2800000)]],$cookies['admin']);
api('GET','/profile/photo?user_id='.$ids['admin'],404,null,$cookies['customer']);
api('GET','/profile/photo',401);
check(in_array('Cache-Control: private, no-store',api('GET','/profile/photo',200,null,$cookies['admin'])['headers'],true),'Photo cache does not survive identity change');
$docPath=Upload::store(['bytes'=>$png,'ext'=>'png']);$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'professional_certificate',?)")->execute([$ids['freelance_worker'],$docPath]);$doc=(int)$db->lastInsertId();
$admin=$cookies['admin'];api('GET','/admin/documents',401);foreach($roles as $role)if($role!=='admin'){api('GET','/admin/documents',403,null,$cookies[$role]);api('GET','/admin/documents/'.$doc.'/file',403,null,$cookies[$role]);}
check(api('GET','/admin/documents/'.$doc.'/file',200,null,$admin)['raw']===$png,'Admin protected document');
check(api('GET','/admin/documents?role=freelance_worker&status=pending&q=updated',200,null,$admin)['data']['total']===1,'Document search/role/status queue');
api('POST','/admin/documents/'.$doc.'/reject',422,['reason'=>' '],$admin);api('POST','/admin/documents/'.$doc.'/verify',200,[],$admin);api('POST','/admin/documents/'.$doc.'/reject',409,['reason'=>'Already reviewed'],$admin);
api('POST','/freelancer/documents',201,['doc_type'=>'other','file'=>['name'=>'synthetic.png','data'=>base64_encode($png)]],$cookies['freelance_worker']);
api('POST','/freelancer/documents',403,['doc_type'=>'other','file'=>['data'=>base64_encode($png)]],$cookies['customer']);
api('PUT','/freelancer/availability',200,['availability_status'=>'available'],$cookies['freelance_worker']);
check(!FreelanceWorkerModel::isVerified($ids['freelance_worker']),'Single approved freelancer doc does not set aggregate verification');
api('POST','/freelancer/bids',403,['offer_id'=>1,'bid_amount_lkr'=>100],$cookies['freelance_worker']);
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'business_registration',?)")->execute([$ids['renting_party'],$docPath]);$business=(int)$db->lastInsertId();
$db->exec("CREATE TRIGGER stage3_business_failure BEFORE UPDATE ON renting_parties FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic business failure'");
api('POST','/admin/documents/'.$business.'/verify',500,[],$admin);check(CredentialDocModel::findForAdmin($business)['verification_status']==='pending','Document and business rollback together');$db->exec('DROP TRIGGER stage3_business_failure');
api('POST','/admin/documents/'.$business.'/reject',200,['reason'=>'Missing details'],$admin);
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'business_registration',?)")->execute([$ids['renting_party'],$docPath]);$older=(int)$db->lastInsertId();
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'business_registration',?)")->execute([$ids['renting_party'],$docPath]);$newer=(int)$db->lastInsertId();
api('POST','/admin/documents/'.$newer.'/reject',200,['reason'=>'Latest missing details'],$admin);
api('POST','/admin/documents/'.$older.'/verify',200,[],$admin);
check(RentingPartyModel::findDetails($ids['renting_party'])['verification_status']==='rejected','Older approval cannot override latest rejection');
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'business_registration',?)")->execute([$ids['renting_party'],$docPath]);$newest=(int)$db->lastInsertId();
api('POST','/admin/documents/'.$newest.'/verify',200,[],$admin);
check(RentingPartyModel::findDetails($ids['renting_party'])['verification_status']==='verified','Latest business registration approval propagates');
$badFile=Upload::store(['bytes'=>'<?php unsafe test bytes','ext'=>'jpg']);
$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'other',?)")->execute([$ids['freelance_worker'],$badFile]);$badId=(int)$db->lastInsertId();
api('GET','/admin/documents/'.$badId.'/file',404,null,$admin);

$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'other',?)")->execute([$ids['customer'],'uploads/../../schema/001_create_users.sql']);$unsafe=(int)$db->lastInsertId();api('GET','/admin/documents/'.$unsafe.'/file',404,null,$admin);
foreach(['suspended','banned'] as $state){$admin=login('admin');$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$state,$ids['admin']]);api('GET','/admin/documents',403,null,$admin);$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin']]);}
$f['doc_race']=$doc;$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url) VALUES(?,'nic',?)")->execute([$ids['freelance_worker'],$docPath]);$f['doc_race']=(int)$db->lastInsertId();
file_put_contents(__DIR__.'/../../tmp/integration-stage3-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Stage 3 profile/photo/document/security/rollback HTTP+SQL checks\n";
