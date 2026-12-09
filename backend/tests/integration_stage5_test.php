<?php
declare(strict_types=1);
if (($argv[1]??'')==='--browser-fixture') {
 require __DIR__.'/week4_fixture.php';week4Safety();
 $f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
 if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic fixture required');
 putenv('EQUIPIFY_DB_NAME='.$f['database']);require __DIR__.'/../models/NotificationModel.php';
 if(!str_contains(str_replace('\\','/',getDbConnection()->query('SELECT @@datadir')->fetchColumn()),'/tmp/'))throw new RuntimeException('Temporary server required');
 foreach(['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role)
  for($i=0;$i<15;$i++)NotificationModel::insert(['user_id'=>$f['ids'][$role],'type'=>'job','title'=>'<script>synthetic</script>','body'=>'Synthetic only page '.$i,'link'=>null]);
 exit;
}
// Reuses the existing guarded HTTP suite, real controller and synthetic fixture.
require __DIR__.'/week5_notification_http_test.php';
$start=$checks;
foreach(['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){
 $cookie=login($role);
 $n=NotificationModel::insert(['user_id'=>$f['ids'][$role],'type'=>'job','title'=>'<script>synthetic</script>','body'=>'Synthetic only','link'=>'//evil.test']);
 $rows=req('/backend/api/notifications?type=job&unread=1&page=999&per_page=1&user_id=999999',200,null,$cookie)['data'];
 check(count($rows['items'])===1 && $rows['items'][0]['notification_id']==$n['notification_id'],'Session recipient and page clamp '.$role);
 check($rows['items'][0]['link']===null,'Unsafe legacy link removed '.$role);
 foreach([[],['all'=>'true'],['all'=>true,'notification_id'=>1],['notification_id'=>0],['notification_id'=>1.5],['all'=>true,'user_id'=>999]] as $bad)req('/backend/api/notifications/read',422,$bad,$cookie);
 check(req('/backend/api/notifications?type=system',200,null,$cookie)['data']['total']>=1,'Unknown type safely ignored');
 req('/backend/api/notifications/read',200,['notification_id'=>$n['notification_id']],$cookie);
 $stamp=$db->query('SELECT read_at FROM notifications WHERE notification_id='.(int)$n['notification_id'])->fetchColumn();
 check(req('/backend/api/notifications/read',200,['notification_id'=>$n['notification_id']],$cookie)['data']['marked']===0,'Repeat read is idempotent');
 check($stamp===$db->query('SELECT read_at FROM notifications WHERE notification_id='.(int)$n['notification_id'])->fetchColumn(),'Repeat preserves timestamp');
 foreach(['suspended','banned','deactivated'] as $status){
  $cookie=login($role);
  $db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$f['ids'][$role]]);
  req('/backend/api/notifications/read',403,['all'=>true],$cookie);
  $db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids'][$role]]);
  req('/backend/api/notifications',401,null,$cookie);
 }
 $cookie=login($role);$changed=$role==='customer'?'renting_party':'customer';
 $db->prepare('UPDATE users SET role=? WHERE user_id=?')->execute([$changed,$f['ids'][$role]]);
 req('/backend/api/notifications',401,null,$cookie);
 $db->prepare('UPDATE users SET role=? WHERE user_id=?')->execute([$role,$f['ids'][$role]]);
}
foreach(['//evil.test','https://evil.test','javascript:alert(1)','/\\evil.test','/%2f%2fevil.test','/%5cevil.test',"/a\n"] as $link)check(NotificationModel::safeLink($link)===null,'Unsafe URL rejected');
check(NotificationModel::safeLink('/frontend/Area%20Manager/Notifications/index.html')!==null,'Encoded local path supported');
$db->prepare("INSERT IGNORE INTO customers(user_id,billing_address) VALUES(?,'Synthetic')")->execute([$f['ids']['customer']]);
$db->prepare('INSERT IGNORE INTO freelance_workers(user_id) VALUES(?)')->execute([$f['ids']['freelance_worker']]);
$worker=login('freelance_worker');
$before=req('/backend/api/freelancer/dashboard',200,null,$worker)['data'];
$db->prepare("INSERT INTO jobs(customer_id,title,equipment,district,site,start_date,end_date,budget_lkr,status,published_at) VALUES(?,'Stage5 synthetic','Crane','Colombo','Synthetic',CURDATE()+INTERVAL 30 DAY,CURDATE()+INTERVAL 31 DAY,5000,'open',NOW())")->execute([$f['ids']['customer']]);$job=(int)$db->lastInsertId();
$db->prepare("INSERT INTO job_bids(job_id,worker_id,bid_amount_lkr,status) VALUES(?,?,4500,'submitted')")->execute([$job,$f['ids']['freelance_worker']]);
$after=req('/backend/api/freelancer/dashboard',200,null,$worker)['data'];
check($after['stats']['open_offers']===$before['stats']['open_offers']+1,'Real offer count');
check($after['stats']['pending_bids']===$before['stats']['pending_bids']+1,'Real own pending bid count');
check($after['stats']['active_jobs']===null && $after['stats']['month_earnings']===null && $after['earnings_chart']===[],'Unsupported metrics unavailable');
check($after['recent_offers'][0]['title']==='Stage5 synthetic','Real recent offer');
$alias=req('/backend/api/freelancer/notifications?type=job',200,null,$worker)['data'];
check($alias===req('/backend/api/notifications?type=job',200,null,$worker)['data'],'Freelancer alias agrees');
$customer=login('customer');req('/backend/api/freelancer/dashboard',403,null,$customer);
echo 'PASS: '.($checks-$start)." Stage 5 integration/security checks\n";
