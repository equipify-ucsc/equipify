<?php
/** Idempotent, synthetic-only demo preparation. Reads SQL; all writes use authorized HTTP APIs. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
foreach(['APP_ENV','EQUIPIFY_ENV'] as $key)if(in_array(strtolower((string)getenv($key)),['prod','production'],true))throw new RuntimeException('Demo seed disabled in production');
$root=realpath(__DIR__.'/../..');
$meta=json_decode(file_get_contents($root.'/tmp/master-review-environment.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_review_test_[a-z0-9_]+\z/',$meta['database']) || $meta['port']!==13307)throw new RuntimeException('Unsafe fixture');
$db=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$meta['database'],'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$actual=$db->query('SELECT DATABASE() db, @@port port, @@datadir datadir')->fetch();
if($actual['db']!==$meta['database'] || (int)$actual['port']!==13307 || realpath($actual['datadir'])!==realpath($meta['datadir']) || !str_starts_with(strtolower(realpath($actual['datadir'])),strtolower($root.DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR)))throw new RuntimeException('Wrong server');
$lock=fopen($root.'/tmp/dishanthan-demo.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Seed already running');
$tables=['users','areas','area_managers','delivery_personnel','maintenance_techs','vehicles','equipment','credential_docs','complaints','complaint_actions','notifications','conversations','messages','deliveries'];
$beforeCounts=[];foreach($tables as $t)$beforeCounts[$t]=(int)$db->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();
$password='Equipify-Test-Only!2026';$cookies=[];$calls=0;
$protected=$db->query("SELECT * FROM users WHERE email IN ('admin@equipify.test','area_manager@equipify.test','customer@equipify.test','renting_party@equipify.test','freelance_worker@equipify.test','delivery_personnel@equipify.test','maintenance_tech@equipify.test') ORDER BY user_id")->fetchAll();
function rows(string $sql,array $p=[]):array{global $db;$s=$db->prepare($sql);$s->execute($p);return $s->fetchAll();}
function one(string $sql,array $p=[]):?array{return rows($sql,$p)[0]??null;}
function api(string $method,string $path,?array $body=null,string $cookie=''):array{
 global $meta,$calls;$headers=[];$c=curl_init('http://localhost:18099/backend/api'.$path);
 curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);$error=curl_error($c);curl_close($c);$calls++;
 if(!in_array('X-Equipify-Test-Database: '.$meta['database'],$headers,true))throw new RuntimeException('HTTP isolation marker mismatch '.$error);
 if($status<200||$status>=300)throw new RuntimeException("$method $path $status $raw");
 return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers];
}
function login(string $email,string $role):string{global $cookies,$password;if(isset($cookies[$email]))return $cookies[$email];$r=api('POST','/auth/login',['email'=>$email,'password'=>$password,'portal'=>$role]);$cookie='';foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (EQUIPIFY_REVIEW_SESSION=[^;]+)/i',$h,$m))$cookie=$m[1];if($cookie==='')throw new RuntimeException('Missing isolated cookie');return $cookies[$email]=$cookie;}
function ensureUser(string $role,int $n,string $endpoint,string $actor='',array $extra=[]):array{
 global $password;$email="demo.$role.$n@equipify.test";$old=one('SELECT * FROM users WHERE email=?',[$email]);if($old)return $old;
 $ordinal=['area_manager'=>10,'delivery_personnel'=>20,'maintenance_tech'=>40,'customer'=>60,'renting_party'=>80,'freelance_worker'=>100][$role]+$n;
 $in=['full_name'=>"SYNTHETIC DEMO $role $n",'email'=>$email,'phone'=>'07789'.str_pad((string)$ordinal,5,'0',STR_PAD_LEFT),'district'=>'Colombo','password'=>$password,'confirm_password'=>$password,'terms'=>true,'address'=>'Synthetic demo address only'];
 api('POST',$endpoint,array_merge($in,$extra),$actor);return one('SELECT * FROM users WHERE email=?',[$email])??throw new RuntimeException('Registration not persisted');
}
$admin=login('admin@equipify.test','admin');$manager=login('area_manager@equipify.test','area_manager');
$areas=rows('SELECT * FROM areas ORDER BY area_id');
for($n=2;$n<=5;$n++){ $name="SYNTHETIC DEMO AREA $n";$a=one('SELECT * FROM areas WHERE name=?',[$name]);if(!$a){api('POST','/admin/areas',['name'=>$name,'description'=>'Synthetic demo area'],$admin);$a=one('SELECT * FROM areas WHERE name=?',[$name]);}$areas[$n-1]=$a;}
$managers=[];
for($n=1;$n<=4;$n++){$u=ensureUser('area_manager',$n,'/admin/area-managers',$admin);$managers[]=$u;$a=one('SELECT area_id FROM area_managers WHERE user_id=?',[$u['user_id']]);if((int)$a['area_id']!==(int)$areas[$n]['area_id'])api('PUT','/admin/area-managers/'.$u['user_id'].'/area',['area_id'=>(int)$areas[$n]['area_id']],$admin);}
$categories=rows('SELECT category_id FROM equipment_categories WHERE is_active=1 ORDER BY category_id');
for($n=1;$n<=9;$n++){
 $cookie=$n<=6?$manager:login($managers[($n-7)%4]['email'],'area_manager');
 ensureUser('delivery_personnel',$n,'/area-manager/delivery-personnel',$cookie,['driving_license_no'=>'DEMO-LIC-'.$n,'license_class'=>['B','C','CE'][$n%3],'license_expiry'=>'2099-12-31']);
 ensureUser('maintenance_tech',$n,'/area-manager/technicians',$cookie,['category_ids'=>[(int)$categories[$n%count($categories)]['category_id']],'years_experience'=>$n]);
}
for($n=1;$n<=7;$n++)ensureUser('customer',$n,'/auth/register');
$png=['name'=>'SYNTHETIC-DEMO-ONLY.png','data'=>'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='];
for($n=1;$n<=6;$n++)ensureUser('renting_party',$n,'/auth/register/renting-party','',['owner_name'=>"SYNTHETIC DEMO owner $n",'business_name'=>"SYNTHETIC DEMO Business $n",'reg_no'=>"DEMO-BR-$n",'br_certificate'=>$png]);
$workers=[];
for($n=1;$n<=8;$n++)$workers[]=ensureUser('freelance_worker',$n,'/auth/register/freelance-worker','',['nic_number'=>'1990'.str_pad((string)(70000000+$n),8,'0',STR_PAD_LEFT),'years_experience'=>$n,'bio'=>'Synthetic demo worker']);
foreach(array_merge([one('SELECT * FROM users WHERE email=?',['freelance_worker@equipify.test'])],$workers) as $w){if(!one("SELECT credential_doc_id FROM credential_docs WHERE user_id=? AND doc_type='professional_certificate'",[$w['user_id']]))api('POST','/freelancer/documents',['doc_type'=>'professional_certificate','file'=>$png],login($w['email'],'freelance_worker'));}
$docs=rows("SELECT d.* FROM credential_docs d JOIN users u ON u.user_id=d.user_id WHERE u.email LIKE 'demo.%@equipify.test' ORDER BY d.credential_doc_id");
foreach($docs as $i=>$doc){if($doc['verification_status']==='pending' && $i%3!==0)api('POST','/admin/documents/'.$doc['credential_doc_id'].($i%3===1?'/verify':'/reject'),$i%3===1?[]:['reason'=>'Synthetic demo: replace unreadable test evidence'],$admin);}
for($n=1;$n<=11;$n++){
 $plate='WP-DMO-'.(7000+$n);if(!one('SELECT vehicle_id FROM vehicles WHERE plate_number=?',[$plate])){
 $v=api('POST','/area-manager/vehicles',['plate_number'=>$plate,'vehicle_type'=>['van','pickup','lorry','truck','flatbed','low_bed_trailer'][$n%6],'max_load_kg'=>2000+$n*100,'cargo_length_m'=>4,'cargo_width_m'=>2,'status'=>$n%4===0?'maintenance':'available'],$manager)['data'];
 if($n===11)api('DELETE','/area-manager/vehicles/'.$v['vehicle_id'],[],$manager);
 }}
$type=one('SELECT type_id FROM equipment_types WHERE is_active=1 AND is_other=1 ORDER BY type_id LIMIT 1');
$owner=login('renting_party@equipify.test','renting_party');
for($n=1;$n<=19;$n++)if(!one('SELECT equipment_id FROM equipment WHERE title=?',["SYNTHETIC DEMO EQUIPMENT $n"]))api('POST','/renting-party/equipment',['type_id'=>(int)$type['type_id'],'title'=>"SYNTHETIC DEMO EQUIPMENT $n",'condition_grade'=>['excellent','good','fair'][$n%3],'district'=>'Colombo','address'=>'Synthetic demo collection address','daily_rate_lkr'=>500+$n*100,'deposit_lkr'=>0,'quantity'=>2,'description'=>'Synthetic demo listing; no rental created','extra_specs'=>'Synthetic demo specification','status'=>$n%5===0?'maintenance':'available'],$owner);
$complainants=['customer'=>'renting_party','renting_party'=>'customer','freelance_worker'=>'customer','delivery_personnel'=>'customer','maintenance_tech'=>'renting_party'];
$cats=['Payment / Billing','Equipment Issue','Delivery Issue','Service Issue','Behaviour / Misconduct','Account Issue','Damage / Loss','Other'];
$n=0;
foreach($complainants as $role=>$target)for($j=0;$j<5;$j++){
 $n++;$subject="SYNTHETIC DEMO COMPLAINT $n";$c=one('SELECT * FROM complaints WHERE subject=?',[$subject]);
 if(!$c){$c=api('POST','/complaints',['against_user_id'=>(int)$meta['ids'][$target],'category'=>$cats[($n-1)%8],'subject'=>$subject,'description'=>'Synthetic evidence only. Prepared for Dishanthan demonstration.','attachment'=>$png],login($role.'@equipify.test',$role))['data'];}
 $id=(int)$c['complaint_id'];$c=one('SELECT * FROM complaints WHERE complaint_id=?',[$id]);
 $severity=['low','medium','high','critical'][$n%4];$priority=['P4','P3','P2','P1'][$n%4];
 if($c['severity']===null && $c['priority']===null){api('POST',"/complaints/$id/classification",['severity'=>$severity,'priority'=>$priority,'expected_version'=>(int)$c['complaint_version']],$admin);$c=one('SELECT * FROM complaints WHERE complaint_id=?',[$id]);}
 $desired=['open','under_review','resolved','dismissed','escalated'][$j];
 if($desired!=='open' && $c['status']==='open'){api('POST',"/complaints/$id/status",['status'=>'under_review','expected_version'=>(int)$c['complaint_version'],'reason'=>'Synthetic investigation started'],$admin);$c=one('SELECT * FROM complaints WHERE complaint_id=?',[$id]);}
 if(in_array($desired,['resolved','dismissed','escalated'],true)&&$c['status']==='under_review')api('POST',"/complaints/$id/".["resolved"=>"resolve","dismissed"=>"dismiss","escalated"=>"escalate"][$desired],['expected_version'=>(int)$c['complaint_version'],'reason'=>'Synthetic demo investigation outcome: '.$desired],$admin);
}
$prefix=['customer'=>'/customer','renting_party'=>'/renting-party','freelance_worker'=>'/freelancer','delivery_personnel'=>'/delivery-personnel','maintenance_tech'=>'/technician'];
foreach([['customer','renting_party'],['customer','freelance_worker'],['customer','delivery_personnel'],['renting_party','maintenance_tech'],['renting_party','delivery_personnel']] as [$from,$to]){
 $cookie=login($from.'@equipify.test',$from);$c=api('POST',$prefix[$from].'/conversations',['participant_user_id'=>(int)$meta['ids'][$to]],$cookie)['data'];$cid=(int)$c['conversation_id'];
 for($j=1;$j<=3;$j++)api('POST',$prefix[$from].'/messages',['conversation_id'=>$cid,'body'=>"SYNTHETIC DEMO $from to $to message $j",'request_key'=>hash('sha256',"dishanthan-demo:$from:$to:$j")],$cookie);
 if($to==='freelance_worker')api('GET',$prefix[$to].'/messages?conversation_id='.$cid,null,login($to.'@equipify.test',$to));
}
foreach([6=>'suspended',7=>'banned'] as $n=>$status){$u=one('SELECT * FROM users WHERE email=?',["demo.customer.$n@equipify.test"]);if($u['account_status']==='active')api('POST','/admin/users/'.$u['user_id'].($status==='suspended'?'/suspend':'/ban'),['reason'=>'Synthetic demo account restriction'],$admin);}
foreach(['admin','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){$cookie=login($role.'@equipify.test',$role);$list=api('GET','/notifications?per_page=100',null,$cookie)['data'];if(!empty($list['items']))api('POST','/notifications/read',['notification_id'=>(int)$list['items'][0]['notification_id']],$cookie);}
$after=rows("SELECT * FROM users WHERE email IN ('admin@equipify.test','area_manager@equipify.test','customer@equipify.test','renting_party@equipify.test','freelance_worker@equipify.test','delivery_personnel@equipify.test','maintenance_tech@equipify.test') ORDER BY user_id");
// Real logins legitimately update these audit timestamps; identities/status/credentials must remain unchanged.
foreach($protected as &$p){unset($p['last_login_at'],$p['updated_at']);}unset($p);
foreach($after as &$p){unset($p['last_login_at'],$p['updated_at']);}unset($p);
if($protected!==$after)throw new RuntimeException('Original seven account identities changed');
$counts=[];foreach($tables as $t)$counts[$t]=(int)$db->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();
$deltas=[];foreach($counts as $t=>$count)$deltas[$t]=$count-$beforeCounts[$t];
$report=['database'=>$meta['database'],'counts'=>$counts,'roles'=>rows('SELECT role,COUNT(*) total FROM users GROUP BY role'),'account_states'=>rows('SELECT account_status,COUNT(*) total FROM users GROUP BY account_status'),'document_states'=>rows('SELECT verification_status,COUNT(*) total FROM credential_docs GROUP BY verification_status'),'complaint_states'=>rows('SELECT status,COUNT(*) total FROM complaints GROUP BY status'),'http_calls'=>$calls,'seven_accounts_preserved'=>true,'blocked'=>['No authorized delivery creation endpoint; no fabricated deliveries/return workflows','No maintenance request schema/API','No admin reactivation endpoint','Area Manager complaint access intentionally closed; no area attribution','No area-manager message permission; no synthetic notification event invented for that role']];
$report['created_this_run']=$deltas;
file_put_contents($root.'/tmp/dishanthan-demo-result.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report,JSON_PRETTY_PRINT)."\n";
foreach($cookies as $cookie)api('POST','/auth/logout',[],$cookie);
