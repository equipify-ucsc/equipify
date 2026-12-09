<?php
/** Approved B: isolated real model/HTTP/persistence/security/rollback/race tests. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
require __DIR__.'/../models/WishlistModel.php';
if(($argv[1]??'')==='--setup'){
    $f=week4Fixture();$db=getDbConnection();$ids=$f['ids'];
    $db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute(['customer_two@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'customer','Synthetic second customer','0778999999']);$ids['customer_two']=(int)$db->lastInsertId();
    foreach(['customer','customer_two'] as $key)$db->prepare('INSERT INTO customers(user_id,billing_address) VALUES(?,?)')->execute([$ids[$key],'Synthetic address']);
    $db->prepare('INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')->execute([$ids['renting_party'],'Synthetic wishlist owner','WISHLIST-ONLY','Synthetic address','Colombo']);
    $type=(int)$db->query('SELECT type_id FROM equipment_types ORDER BY type_id LIMIT 1')->fetchColumn();$equipment=[];
    for($i=0;$i<18;$i++){$db->prepare('INSERT INTO equipment(owner_id,type_id,title,condition_grade,district,address,daily_rate_lkr) VALUES(?,?,?,?,?,?,?)')->execute([$ids['renting_party'],$type,'Synthetic wishlist '.$i.' <img src=x onerror=window.WISHLIST_XSS=1>','good','Colombo','Synthetic address',1000+$i*100]);$equipment[]=(int)$db->lastInsertId();}
    $f['ids']=$ids;$f['equipment']=$equipment;$f['type']=$type;file_put_contents(__DIR__.'/../../tmp/master-wishlist-fixture.json',json_encode($f,JSON_PRETTY_PRINT));echo 'SETUP '.$f['database']."\n";exit;
}
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/master-wishlist-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic fixture required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();if(!str_contains(str_replace('\\','/',$db->query('SELECT @@datadir')->fetchColumn()),'/tmp/'))throw new RuntimeException('Isolated datadir required');
$id=$f['ids']['customer'];$ids=$f['ids'];$equipment=$f['equipment'];
if(($argv[1]??'')==='--worker'){
    echo "READY\n";flush();fgets(STDIN);
    try{echo json_encode(WishlistModel::add($id,(int)$argv[2]))."\n";}catch(DomainException $e){echo 'REJECT '.$e->getCode()."\n";}exit;
}
$checks=0;$testPort=(int)(getenv('EQUIPIFY_WISHLIST_HTTP_PORT')?:18101);if($testPort<18000 || $testPort>19999)throw new RuntimeException('Isolated HTTP port required');$base='http://127.0.0.1:'.$testPort;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function reject(callable $op,string $label):void{try{$op();}catch(Throwable $e){check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
function req(string $verb,string $path,int $expected,?array $body=null,string $cookie=''):array{
 global $base,$f;$headers=[];$c=curl_init($base.'/backend/api'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$verb,CURLOPT_COOKIE=>$cookie,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Isolated real bootstrap marker');check($status===$expected,"$verb $path expected $expected got $status: $raw");return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers];
}
function login(string $key):string{$role=$key==='customer_two'?'customer':$key;$r=req('POST','/auth/login',200,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('No cookie');}
check(WishlistModel::schemaSupported(),'Complete approved schema supports persistence');
$noticeBefore=(int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
foreach([['GET','/customer/wishlist',null],['POST','/customer/wishlist',['equipment_id'=>$equipment[0]]],['DELETE','/customer/wishlist/'.$equipment[0],[]]] as [$verb,$path,$body]){
 req($verb,$path,401,$body);
 foreach(['admin','area_manager','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role)req($verb,$path,403,$body,login($role));
}
$cookie=login('customer');$other=login('customer_two');check(req('GET','/customer/wishlist',200,null,$cookie)['data']['items']===[],'Real empty wishlist');
foreach([0,-1,true,1.5,[],null,'1 OR 1=1'] as $bad)req('POST','/customer/wishlist',422,['equipment_id'=>$bad],$cookie);
req('POST','/customer/wishlist',422,['equipment_id'=>$equipment[0],'customer_id'=>$ids['customer_two']],$cookie);
foreach(['','1 OR 1=1','1,,2',str_repeat('1,',50).'1'] as $bad)req('GET','/customer/wishlist?equipment_ids='.urlencode($bad),422,null,$cookie);
$a=req('POST','/customer/wishlist',201,['equipment_id'=>$equipment[0]],$cookie)['data'];$stamp=$db->query('SELECT created_at FROM wishlist_items')->fetchColumn();
$b=req('POST','/customer/wishlist',200,['equipment_id'=>$equipment[0]],$cookie)['data'];check($a['created'] && !$b['created'],'Repeated add returns persisted existing relation');
check((int)$db->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn()===1 && $stamp===$db->query('SELECT created_at FROM wishlist_items')->fetchColumn(),'Duplicate add does not reset saved time');
req('POST','/customer/wishlist',201,['equipment_id'=>$equipment[1]],$other);
check(req('GET','/customer/wishlist?customer_id='.$ids['customer_two'],200,null,$cookie)['data']['items'][0]['equipment_id']===$equipment[0],'Forged owner query cannot read foreign saved relation');
check(!req('DELETE','/customer/wishlist/'.$equipment[1],200,[],$cookie)['data']['removed'],'Foreign owner relation cannot be deleted');
check(req('GET','/customer/wishlist',200,null,$other)['data']['total']===1,'Other account saved relation survives foreign removal attempt');
req('POST','/auth/logout',200,[],$cookie);req('GET','/customer/wishlist',401,null,$cookie);$cookie=login('customer');check(req('GET','/customer/wishlist',200,null,$cookie)['data']['total']===1,'Saved relation survives logout/login');
foreach($equipment as $target)WishlistModel::add($id,$target);
$page=req('GET','/customer/wishlist?per_page=8&page=2&sort=price_asc',200,null,$cookie)['data'];check(count($page['items'])===8 && $page['total']===18 && $page['items'][0]['equipment_id']===$equipment[8],'Filtering/pagination follows saved public records');
$search=req('GET','/customer/wishlist?q=Synthetic%20wishlist%2017',200,null,$cookie)['data'];check($search['total']===1 && str_contains($search['items'][0]['title'],'<img'),'Search preserves literal text without fabricating fields');
check(req('GET','/customer/wishlist?equipment_ids='.$equipment[1].','.$equipment[0].'&per_page=50',200,null,$cookie)['data']['total']===2,'Bounded batch selectors support persisted browse hearts');
$db->prepare("UPDATE equipment SET status='retired' WHERE equipment_id=?")->execute([$equipment[0]]);
check(req('GET','/customer/wishlist?equipment_ids='.$equipment[0],200,null,$cookie)['data']['items']===[],'Retired saved listing is hidden');
req('POST','/customer/wishlist',404,['equipment_id'=>$equipment[0]],$cookie);
check((int)$db->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id='.$id.' AND equipment_id='.$equipment[0])->fetchColumn()===1,'Hiding does not silently erase saved relation');
check(req('DELETE','/customer/wishlist/'.$equipment[0],200,[],$cookie)['data']['removed'],'Owned hidden relation can be removed');
$db->prepare("UPDATE equipment SET status='available' WHERE equipment_id=?")->execute([$equipment[0]]);
$db->prepare('UPDATE equipment_types SET is_active=0 WHERE type_id=?')->execute([$f['type']]);check(req('GET','/customer/wishlist',200,null,$cookie)['data']['total']===0,'Catalogue deactivation hides saved listings under same visibility rule');$db->prepare('UPDATE equipment_types SET is_active=1 WHERE type_id=?')->execute([$f['type']]);
foreach(['suspended','banned','deactivated'] as $status)foreach([['GET','/customer/wishlist',null],['POST','/customer/wishlist',['equipment_id'=>$equipment[0]]],['DELETE','/customer/wishlist/'.$equipment[1],[]]] as [$verb,$path,$body]){
 $c=login('customer');$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$id]);try{req($verb,$path,403,$body,$c);}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$id]);}req('GET','/customer/wishlist',401,null,$c);
}
reject(fn()=>WishlistModel::add($ids['admin'],$equipment[0]),'Model denies wrong role even without controller');
WishlistModel::remove($id,$equipment[2]);$before=(int)$db->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn();
$db->beginTransaction();WishlistModel::add($id,$equipment[2]);$db->rollBack();check((int)$db->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn()===$before,'Caller rollback retains transaction ownership');
$db->exec("CREATE TRIGGER wishlist_failure BEFORE INSERT ON wishlist_items FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");try{reject(fn()=>WishlistModel::add($id,$equipment[2]),'Failed insert rolls back');}finally{$db->exec('DROP TRIGGER wishlist_failure');}check((int)$db->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn()===$before,'No successful phantom save');
$db->exec('ALTER TABLE wishlist_items ADD INDEX test_customer(customer_id), DROP PRIMARY KEY');try{check(!WishlistModel::schemaSupported(),'Partial schema without unique ownership key fails readiness');reject(fn()=>WishlistModel::add($id,$equipment[2]),'Partial schema blocks writes');}finally{$db->exec('ALTER TABLE wishlist_items ADD PRIMARY KEY(customer_id,equipment_id), DROP INDEX test_customer');}
check(WishlistModel::schemaSupported(),'Approved schema restored after partial-install test');
$savedTimes=$db->query('SELECT customer_id,equipment_id,created_at FROM wishlist_items ORDER BY customer_id,equipment_id')->fetchAll();
$db->exec('ALTER TABLE wishlist_items MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
try{check(!WishlistModel::schemaSupported(),'Mutable creation timestamps require compatibility review');reject(fn()=>WishlistModel::add($id,$equipment[2]),'Incompatible timestamp schema blocks writes');}finally{$db->exec('ALTER TABLE wishlist_items MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');}
check($savedTimes===$db->query('SELECT customer_id,equipment_id,created_at FROM wishlist_items ORDER BY customer_id,equipment_id')->fetchAll(),'Schema validation never rewrites saved timestamps');
function worker(int $target):array{$p=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$target],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p)||trim(fgets($pipes[1]))!=='READY')throw new RuntimeException('Worker startup');return [$p,$pipes];}
function finish(array $job):string{[$p,$pipes]=$job;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($err.$out);return trim($out);}
$jobs=[worker($equipment[2]),worker($equipment[2])];foreach($jobs as [$p,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$one=json_decode(finish($jobs[0]),true);$two=json_decode(finish($jobs[1]),true);check((int)$one['created']+(int)$two['created']===1,'Separate-process duplicate submissions create once');
$target=$equipment[0];WishlistModel::remove($id,$target);$db->beginTransaction();$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$id]);$job=worker($target);fwrite($job[1][0],"GO\n");fclose($job[1][0]);usleep(200000);check(proc_get_status($job[0])['running'],'Write waits for in-flight sanction');$db->commit();check(finish($job)==='REJECT 403','Committed sanction rejects waiting save');$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$id]);
check((int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===$noticeBefore,'Private wishlist actions emit no notifications');
foreach($equipment as $target)WishlistModel::add($id,$target);
echo "PASS: $checks wishlist real-bootstrap/ownership/persistence/duplicate/visibility/sanction/rollback/process-race checks\n";
