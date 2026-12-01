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

require __DIR__.'/../models/NotificationModel.php';$db=getDbConnection();
$admin=login('admin');$owner=login('customer');$other=login('delivery_personnel');$manager=login('area_manager');
req('/backend/api/notifications',401);req('/backend/api/notifications/unread-count',401);req('/backend/api/notifications/read',401,['all'=>true]);
$adminBefore=req('/backend/api/notifications/unread-count',200,null,$admin)['data']['count'];
$create=['against_user_id'=>$f['ids']['renting_party'],'category'=>'Other','subject'=>'SECRET preview subject','description'=>'SECRET evidence and personal details'];
$row=req('/backend/api/complaints',201,$create,$owner)['data'];$id=$row['complaint_id'];$path='/backend/api/complaints/'.$id;
check(req('/backend/api/notifications/unread-count',200,null,$admin)['data']['count']===$adminBefore+1,'Admin unread increments');
$feed=req('/backend/api/notifications?type=complaint',200,null,$admin)['data']['items'];$matches=array_values(array_filter($feed,fn($n)=>str_contains($n['body'],'Complaint #'.$id.' ')));$notice=$matches[0]??[];check(str_contains($notice['body'],'#'.$id)&&!str_contains(json_encode($notice),'SECRET'),'Admin safe preview');check(!isset($notice['event_key']),'Internal dedup key not exposed');req($notice['link'],200,null,$admin);
$ownerBefore=req('/backend/api/notifications/unread-count',200,null,$owner)['data']['count'];
foreach(['under_review','escalated','under_review','resolved'] as $i=>$status){$version=$row['complaint_version'];$row=req($path.'/status',200,['status'=>$status,'expected_version'=>$version,'reason'=>'SECRET internal reason'],$admin)['data'];req($path.'/status',409,['status'=>$status,'expected_version'=>$version,'reason'=>'Stale'],$admin);}
check(req('/backend/api/notifications/unread-count',200,null,$owner)['data']['count']===$ownerBefore+4,'Correct workflow unread delta');
$ownerFeed=req('/backend/api/notifications?type=complaint',200,null,$owner)['data']['items'];$owned=$ownerFeed[0];check(!str_contains(json_encode($ownerFeed),'SECRET'),'Workflow feed has no private reasons');req($owned['link'],200,null,$owner);
check(req('/backend/api/notifications/read',200,['notification_id'=>$owned['notification_id']],$other)['data']['marked']===0,'Foreign mark-read isolated');check(req('/backend/api/notifications/read',200,['notification_id'=>$owned['notification_id']],$owner)['data']['marked']===1,'Owner marks read');check(req('/backend/api/notifications/read',200,['notification_id'=>$owned['notification_id']],$owner)['data']['marked']===0,'Read repeat no-op');
$managerItems=req('/backend/api/notifications?type=complaint',200,null,$manager)['data'];check($managerItems['total']===0,'No manager complaint notices');req($path,403,null,$manager);
$escalation=$db->prepare('SELECT notification_id FROM notifications WHERE user_id=? AND event_key=?');$escalation->execute([$f['ids']['admin'],'complaint:'.$id.':version:2:escalation']);check((bool)$escalation->fetchColumn(),'Persisted Admin escalation event');
$db->exec("CREATE TRIGGER notification_http_failure BEFORE INSERT ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");$before=(int)$db->query('SELECT COUNT(*) FROM complaints')->fetchColumn();try{req('/backend/api/complaints',500,$create,$owner);check((int)$db->query('SELECT COUNT(*) FROM complaints')->fetchColumn()===$before,'HTTP notification failure rolled back submission');}finally{$db->exec('DROP TRIGGER notification_http_failure');}
// Dedicated active Admin is demoted after receiving a safe Admin-only event.
$key='notice_admin_'.bin2hex(random_bytes(4));$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'admin','Synthetic notice Admin','077'.random_int(1000000,9999999)]);$demoted=(int)$db->lastInsertId();
req('/backend/api/complaints',201,$create,$owner);check(NotificationModel::unreadCount($demoted)>0,'New active Admin selected');$db->prepare("UPDATE users SET role='area_manager' WHERE user_id=?")->execute([$demoted]);
$login=req('/backend/api/auth/login',200,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>'area_manager']);$cookie='';foreach($login['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))$cookie=$m[1];check(req('/backend/api/notifications?type=complaint',200,null,$cookie)['data']['total']===0&&req('/backend/api/notifications/unread-count',200,null,$cookie)['data']['count']===0,'Role change hides old Admin events/count');
req('/backend/api/notifications/read',200,['all'=>true],$owner);check(req('/backend/api/notifications/unread-count',200,null,$owner)['data']['count']===0,'Mark all refreshes unread');
echo "PASS: $checks Prompt 6 notification HTTP/unread/navigation/security checks\n";
