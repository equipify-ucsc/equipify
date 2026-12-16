<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();require __DIR__.'/../models/UserModel.php';
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/week7-fixture.json')),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']) || $f['http_port']!==18107)throw new RuntimeException('Wrong fixture');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))throw new RuntimeException('Wrong datadir');
$checks=0;function check(bool $ok,string $why):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$why);$checks++;}
function req(string $path,int $expected,string $cookie='',?array $body=null,string $method='GET'):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:18107/backend/api'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Isolated marker');check($status===$expected,$path.' expected '.$expected.' actual '.$status.' '.($status!==$expected?substr($raw,0,300):''));
 return ['data'=>json_decode($raw,true)['data']??null,'raw'=>$raw,'headers'=>$headers];
}
function login(string $key):string{$role=str_starts_with($key,'manager_')?'area_manager':(str_starts_with($key,'tech_')?'maintenance_tech':$key);$suffix=str_starts_with($key,'tech_')?'week7.test':'week4.test';$r=req('/auth/login',200,'',['email'=>$key.'@'.$suffix,'password'=>'Week4-Test-Only!42','portal'=>$role],'POST');foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('No cookie');}
$driver='/area-manager/delivery-personnel/'.$f['ids']['delivery_personnel'];$tech='/area-manager/technicians/'.$f['ids']['tech_local'];
foreach([$driver,$tech,$driver.'/photo','/notification-preferences'] as $path)req($path,401);
foreach(['admin','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){$c=login($role);req($driver,403,$c);req($tech,403,$c);req($driver.'/photo',403,$c);req($driver.'/availability',403,$c,['availability_status'=>'unavailable','expected_status'=>'available'],'PUT');}
$c=login('area_manager');
foreach([$driver,$tech] as $path){$r=req($path,200,$c)['data'];check((int)$r['area_id']===1,'Correct area');foreach(['password_hash','reset_token','nic_number','address_line','profile_photo_url','status_reason'] as $field)check(!array_key_exists($field,$r),'Sensitive field excluded '.$field);check(isset($r['created_at'],$r['availability_status'],$r['account_status']),'Stored fields present');}
$profile=req($driver,200,$c)['data'];check($profile['delivery_activity']['counts']['delivered']===12,'Real delivered records');check($profile['delivery_activity']['current_total']===1,'Real in-transit record');
$profile=req($tech,200,$c)['data'];check(count($profile['service_categories'])===1,'Registered category mapping');check($profile['maintenance_activity']['available']===false,'No fake maintenance history');
$db->prepare('UPDATE maintenance_techs SET bio=? WHERE user_id=?')->execute(['<img src=x onerror=window.W7_XSS=1> SYNTHETIC literal profile text',$f['ids']['tech_peer']]);
foreach([$driver.'/photo',$tech.'/photo'] as $path){$r=req($path,200,$c);check(str_starts_with($r['raw'],"\x89PNG"),'Actual image bytes');check(in_array('Cache-Control: private, no-store',$r['headers'],true),'Photo no-store');check(in_array('X-Content-Type-Options: nosniff',$r['headers'],true),'Photo nosniff');}
req('/area-manager/delivery-personnel/'.$f['ids']['driver_two'].'/photo',404,$c);
foreach(['0','-1','abc','999999999999999999999',rawurlencode("1 OR 1=1")] as $bad)req('/area-manager/delivery-personnel/'.$bad,404,$c);
req('/area-manager/delivery-personnel/'.$f['ids']['customer'],404,$c);
req('/area-manager/technicians/'.$f['ids']['delivery_personnel'],404,$c);
req('/area-manager/delivery-personnel/'.$f['ids']['driver_foreign'],404,$c);
req('/area-manager/delivery-personnel/'.$f['ids']['driver_foreign'].'/photo',404,$c);
req('/area-manager/technicians/'.$f['ids']['tech_foreign'],404,$c);
$foreign=login('manager_foreign');req($driver,404,$foreign);req($driver.'/photo',404,$foreign);req($tech,404,$foreign);
$photo=UserModel::profilePhotoPath($f['ids']['delivery_personnel']);$db->prepare('UPDATE users SET profile_photo_url=? WHERE user_id=?')->execute(['../../config/db_config.php',$f['ids']['delivery_personnel']]);try{req($driver.'/photo',404,$c);}finally{UserModel::setProfilePhoto($f['ids']['delivery_personnel'],$photo);}
$free='/area-manager/delivery-personnel/'.$f['ids']['driver_expired'];$prior=req($free,200,$c)['data']['availability_status'];
$body=['availability_status'=>$prior==='available'?'unavailable':'available','expected_status'=>$prior];
$snapshot=$db->query('SELECT * FROM deliveries ORDER BY delivery_id')->fetchAll();req($free.'/availability',200,$c,$body,'PUT');
check(req($free,200,$c)['data']['availability_status']===$body['availability_status'],'Availability GET durability');req($free.'/availability',409,$c,$body,'PUT');
$peer=login('manager_peer');req($free.'/availability',200,$peer,['availability_status'=>$prior,'expected_status'=>$body['availability_status']],'PUT');
check($db->query('SELECT * FROM deliveries ORDER BY delivery_id')->fetchAll()===$snapshot,'Toggle does not mutate deliveries');
req($free.'/availability',404,$foreign,['availability_status'=>'available','expected_status'=>$prior],'PUT');
foreach(['busy','suspended','anything'] as $status)req($free.'/availability',422,$c,['availability_status'=>$status,'expected_status'=>$prior],'PUT');
req($driver.'/availability',409,$c,['availability_status'=>'unavailable','expected_status'=>'available'],'PUT');
req('/area-manager/delivery-personnel/'.$f['ids']['driver_two'].'/availability',409,$c,['availability_status'=>'unavailable','expected_status'=>'available'],'PUT');
req('/area-manager/delivery-personnel/'.$f['ids']['driver_busy'].'/availability',409,$c,['availability_status'=>'available','expected_status'=>'available'],'PUT');
req($tech.'/availability',404,$c,['availability_status'=>'unavailable','expected_status'=>'available'],'PUT');
foreach(['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){
 $cookie=login($role);$p=req('/notification-preferences',200,$cookie)['data'];check($p['supported']&&$p['category']==='message'&&$p['channel']==='in_app','Approved preference scope '.$role);
 $body=['category'=>'message','channel'=>'in_app','enabled'=>!$p['enabled'],'expected_version'=>$p['version']];$after=req('/notification-preferences',200,$cookie,$body,'PUT')['data'];
 check(req('/notification-preferences',200,login($role))['data']['enabled']===$body['enabled'],'Preference survives login '.$role);
 req('/notification-preferences',409,$cookie,$body,'PUT');req('/notification-preferences',200,$cookie,array_replace($body,['enabled'=>$p['enabled'],'expected_version'=>$after['version']]),'PUT');
}
$c=login('area_manager');$before=req('/notification-preferences',200,$c)['data'];
foreach([['category'=>'complaint'],['channel'=>'email'],['enabled'=>'false'],['expected_version'=>-1],['user_id'=>$f['ids']['manager_foreign']]] as $bad)req('/notification-preferences',422,$c,array_replace(['category'=>'message','channel'=>'in_app','enabled'=>false,'expected_version'=>$before['version']],$bad),'PUT');
$admin=login('admin');$notices=req('/notifications?type=complaint',200,$admin)['data'];check($notices['total']>=4,'Existing real Admin system alerts');foreach($notices['items'] as $n)check(!str_contains($n['body'],'Synthetic complaint workflow'),'Preview excludes private complaint text');
$count=req('/notifications/unread-count',200,$admin)['data']['count'];check($count>0,'Unread Admin notices');$id=(int)$notices['items'][0]['notification_id'];req('/notifications/read',200,$c,['notification_id'=>$id],'POST');check(req('/notifications/unread-count',200,$admin)['data']['count']===$count,'Manager cannot mark Admin notice');
check(req('/notifications?type=complaint',200,$c)['data']['total']===0,'No manager complaint leakage');
$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$f['ids']['area_manager']]);try{req($driver,403,$c);req('/notification-preferences',401,$c,['category'=>'message','channel'=>'in_app','enabled'=>false,'expected_version'=>$before['version']],'PUT');}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids']['area_manager']]);}
echo "PASS: $checks Week 7 real HTTP/profile/photo/availability/preference/notification/role/area/security checks.\n";
