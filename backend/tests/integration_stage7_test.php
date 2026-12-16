<?php
/** Real-bootstrap tests on a guarded disposable database; no original DB or mail. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/week4_fixture.php';
week4Safety();
require __DIR__ . '/../models/JobModel.php';
if (($argv[1] ?? '') === '--setup') {
    $f = week4Fixture(); $db = getDbConnection(); $ids = $f['ids'];
    foreach (['customer_two','customer_empty'] as $key) {
        $q=$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)');
        $q->execute([$key.'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'customer','Synthetic '.$key,'077'.random_int(1000000,9999999)]);
        $ids[$key]=(int)$db->lastInsertId();
    }
    foreach (['customer','customer_two','customer_empty'] as $key) $db->prepare('INSERT INTO customers(user_id,billing_address) VALUES(?,?)')->execute([$ids[$key],'Synthetic address']);
    $db->exec('INSERT INTO freelance_workers(user_id) VALUES('.$ids['freelance_worker'].')');
    $f['ids']=$ids; $f['jobs']=[];
    foreach (['customer','customer_two'] as $key) {
        $n=$key==='customer'?19:3;
        for($i=0;$i<$n;$i++) {
            $status=['draft','open','hired','completed','cancelled'][$i%5];
            $job=['title'=>$key.' private job '.$i.' <img src=x onerror=window.HISTORY_XSS=1>', 'equipment'=>'Synthetic excavator','description'=>'Private synthetic description','district'=>'Colombo','site'=>'Synthetic site','start_date'=>'2099-01-'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT),'end_date'=>'2099-02-01','budget_lkr'=>(string)(1000+$i*100)];
            $id=JobModel::insert($ids[$key],$job,$status!=='draft');
            $q=$db->prepare('UPDATE jobs SET status=?,hired_worker_id=?,hired_at=?,completed_at=?,cancelled_at=? WHERE job_id=?');
            $hired=in_array($status,['hired','completed'],true);
            $q->execute([$status,$hired?$ids['freelance_worker']:null,$hired?'2026-01-01 00:00:00':null,$status==='completed'?'2026-01-02 00:00:00':null,$status==='cancelled'?'2026-01-02 00:00:00':null,$id]);
            if($hired || $status==='open') {
                $q=$db->prepare('INSERT INTO job_bids(job_id,worker_id,bid_amount_lkr,message,status) VALUES(?,?,?,?,?)');
                $q->execute([$id,$ids['freelance_worker'],900+$i*100,'Synthetic bid <script>window.HISTORY_XSS=1</script>',$hired?'won':'submitted']);
            }
            $f['jobs'][$key][]=$id;
        }
    }
    file_put_contents(__DIR__.'/../../tmp/integration-stage7-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
    echo 'SETUP '.$f['database']."\n"; exit;
}
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage7-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic database required');
putenv('EQUIPIFY_DB_NAME='.$f['database']); $db=getDbConnection();
if(!str_contains(str_replace('\\','/',$db->query('SELECT @@datadir')->fetchColumn()),'/tmp/'))throw new RuntimeException('Temporary server required');
if (($argv[1] ?? '') === '--catalogue-fixture') {
    $db->prepare('INSERT IGNORE INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')->execute([$f['ids']['renting_party'],'Synthetic Stage7 owner','STAGE7','Synthetic address','Colombo']);
    $db->exec("INSERT IGNORE INTO equipment_categories(slug,name) VALUES('stage7-synthetic','Stage7 synthetic')");
    $category=(int)$db->query("SELECT category_id FROM equipment_categories WHERE slug='stage7-synthetic'")->fetchColumn();
    $db->prepare('INSERT IGNORE INTO equipment_types(category_id,slug,name) VALUES(?,?,?)')->execute([$category,'stage7-synthetic','Stage7 synthetic machine']);
    $type=(int)$db->query("SELECT type_id FROM equipment_types WHERE slug='stage7-synthetic'")->fetchColumn();
    if(!$db->query("SELECT 1 FROM equipment WHERE title='Stage7 synthetic listing'")->fetchColumn())$db->prepare('INSERT INTO equipment(owner_id,type_id,title,condition_grade,district,address,daily_rate_lkr) VALUES(?,?,?,?,?,?,?)')->execute([$f['ids']['renting_party'],$type,'Stage7 synthetic listing','good','Colombo','Synthetic address',1000]);
    echo "SETUP: synthetic catalogue listing for unavailable-wishlist browser verification\n"; exit;
}
$checks=0; $ids=$f['ids']; $base='http://127.0.0.1:18098';
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function req(string $method,string $path,int $expected,?array $body=null,string $cookie=''):array {
    global $base,$f; $headers=[]; $c=curl_init($base.'/backend/api'.$path);
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
    if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));
    $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
    check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Database isolation marker');
    check($status===$expected,"$method $path expected $expected got $status: $raw");
    return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers,'raw'=>$raw];
}
function login(string $key):string {
    $role=str_starts_with($key,'customer')?'customer':$key;
    $r=req('POST','/auth/login',200,['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);
    foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];
    throw new RuntimeException('Missing session cookie');
}
$own=$f['jobs']['customer'][0];$foreign=$f['jobs']['customer_two'][0];
$body=['title'=>'Stage7 created','equipment'=>'Synthetic equipment','description'=>'Synthetic','district'=>'Colombo','site'=>'Synthetic','start_date'=>'2099-03-01','end_date'=>'2099-03-02','budget_lkr'=>'1234.50'];
$routes=[['GET','/customer/jobs',null],['POST','/customer/jobs',$body],['GET','/customer/jobs/'.$own,null],['PUT','/customer/jobs/'.$own,$body],['DELETE','/customer/jobs/'.$own,null],['GET','/customer/jobs/'.$own.'/bids',null],['POST','/customer/jobs/'.$own.'/publish',[]],['POST','/customer/jobs/'.$own.'/hire',['bid_id'=>1]],['POST','/customer/jobs/'.$own.'/complete',[]]];
foreach($routes as [$verb,$path,$input])req($verb,$path,401,$input);
foreach(['admin','area_manager','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){$cookie=login($role);foreach($routes as [$verb,$path,$input])req($verb,$path,403,$input,$cookie);}
$cookie=login('customer');$other=login('customer_two');
foreach(['customer'=>$cookie,'customer_two'=>$other] as $key=>$c){
    $list=req('GET','/customer/jobs?customer_id='.$ids[$key==='customer'?'customer_two':'customer'].'&q=%27%20OR%201=1',200,null,$c)['data'];
    check(array_column($list,'job_id')===array_reverse($f['jobs'][$key]),'List is owner-scoped and newest first');
    foreach($list as $row){check(!isset($row['customer_id']) && $row['budget_lkr']>0,'Presenter provides supported budget and no ownership override');check($row['start_date']!==null && $row['status']!==null,'Dates and supported status preserved');}
}
check(req('GET','/customer/jobs',200,null,login('customer_empty'))['data']===[],'Real empty history');
foreach($routes as [$verb,$path,$input])if(str_contains($path,'/'.$own))req($verb,str_replace('/'.$own,'/'.$foreign,$path),404,$input,$cookie);
check(JobModel::findForCustomer($foreign,$ids['customer'])===null,'Model foreign ownership exclusion');
foreach(['suspended','banned','deactivated'] as $status)foreach($routes as [$verb,$path,$input]) {
    $c=login('customer');$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$ids['customer']]);
    try{req($verb,$path,403,$input,$c);}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['customer']]);}
    req('GET','/customer/jobs',401,null,$c);
}
$c=login('customer');$db->prepare("UPDATE users SET role='admin' WHERE user_id=?")->execute([$ids['customer']]);
try{req('GET','/customer/jobs',401,null,$c);}finally{$db->prepare("UPDATE users SET role='customer' WHERE user_id=?")->execute([$ids['customer']]);}
$cookie=login('customer');
$created=req('POST','/customer/jobs',201,$body+['customer_id'=>$ids['customer_two']],$cookie)['data'];$new=$created['job_id'];
check(JobModel::findForCustomer($new,$ids['customer'])!==null && JobModel::findForCustomer($new,$ids['customer_two'])===null,'Create ignores forged owner');
req('PUT','/customer/jobs/'.$new,200,$body+['status'=>'completed'],$cookie);
req('POST','/customer/jobs/'.$new.'/publish',200,[],$cookie);
check(req('DELETE','/customer/jobs/'.$new,200,null,$cookie)['data']['outcome']==='cancelled','Open removal preserves cancelled history');
check(req('GET','/customer/jobs/'.$new,200,null,$cookie)['data']['status']==='cancelled','Cancelled history persists');
$draft=req('POST','/customer/jobs',201,$body,$cookie)['data']['job_id'];req('DELETE','/customer/jobs/'.$draft,200,null,$cookie);req('GET','/customer/jobs/'.$draft,404,null,$cookie);
$bidJob=$f['jobs']['customer'][1];req('PUT','/customer/jobs/'.$bidJob,409,$body,$cookie);
$bids=req('GET','/customer/jobs/'.$bidJob.'/bids',200,null,$cookie)['data'];check(count($bids)===1 && str_contains($bids[0]['message'],'<script>'),'Real bids preserve literal text');
$bid=(int)$db->query('SELECT bid_id FROM job_bids WHERE job_id='.$bidJob)->fetchColumn();req('POST','/customer/jobs/'.$bidJob.'/hire',200,['bid_id'=>$bid],$cookie);req('POST','/customer/jobs/'.$bidJob.'/complete',200,[],$cookie);req('POST','/customer/jobs/'.$bidJob.'/complete',409,[],$cookie);
check(req('GET','/customer/jobs/'.$bidJob,200,null,$cookie)['data']['hired_worker_name']==='Synthetic freelance_worker','Worker details survive completion');
req('POST','/auth/logout',200,[],$cookie);req('GET','/customer/jobs',401,null,$cookie);
$again=login('customer');check(req('GET','/customer/jobs/'.$new,200,null,$again)['data']['status']==='cancelled','History survives logout and subsequent login');
$tables=$db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);check(!array_intersect($tables,['rentals','rental_requests']),'Rental schema gap remains verified');
foreach(['/rentals','/customer/rentals','/wishlist'] as $path)foreach(['GET','POST','DELETE'] as $verb)req($verb,$path,404,$verb==='GET'?null:[],$again);
foreach(['Rental History'] as $page){$html=file_get_contents(__DIR__.'/../../frontend/Customer/'.$page.'/index.html');check(!str_contains($html,'data-remove')&&!str_contains($html,'data-action="cancel"')&&!str_contains($html,'data-move-to-request')&&str_contains($html,'currently unavailable'),'Unsupported page makes no simulated operations');}
req('GET','/customer/wishlist',200,null,$again);
check(in_array('wishlist_items',$tables,true),'Approved proposal B now supplies wishlist persistence schema');
echo "PASS: $checks Stage 7 real-bootstrap history/ownership/account/workflow and gap checks\n";
echo "BLOCKED: rental history data still requires its missing approved backend/schema; wishlist is covered by the dedicated approved-B suites.\n";
