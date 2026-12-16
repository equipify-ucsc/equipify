<?php
/** Native HTTP + actual model/security checks on the owned synthetic Week 6 fixture. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();require __DIR__.'/../models/DeliveryModel.php';
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week6-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']) || $f['http_port']!==18106)throw new RuntimeException('Unsafe fixture');
putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))throw new RuntimeException('Wrong datadir');
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function rejects(callable $fn,int $status):void{try{$fn();}catch(DomainException $e){check($e->getCode()===$status,'Expected rejection '.$status);return;}throw new LogicException('Expected rejection');}
function listing(array $options=[]):array{return DeliveryModel::listing(1,1,50,'',$options);}
$before=(int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$active=listing(['view'=>'active']);check($active['total']===4,'Only assigned and in-transit deliveries are active');
foreach($active['items'] as $d){check(in_array($d['status'],['assigned','in_transit'],true),'Active statuses');check(isset($d['updated_at']),'Actual last-update time');check(!array_key_exists('delivery_type',$d),'No invented type');}
$history=listing(['view'=>'history']);check($history['total']===16,'Only terminal delivery history');
foreach($history['items'] as $d){check(in_array($d['status'],['delivered','cancelled'],true),'Terminal history');if($d['status']==='delivered')check($d['completed_at']!==null,'Completion comes from persisted action');else check($d['completed_at']===null,'Cancellation is not completion');}
$paged=DeliveryModel::listing(1,999,5,'',['view'=>'history','sort'=>'delivery_id','direction'=>'asc']);check($paged['page']===4&&count($paged['items'])===1,'History page clamp');
$ids=array_column(listing(['sort'=>'delivery_id','direction'=>'asc'])['items'],'delivery_id');check($ids===array_values(array_unique($ids)),'Stable unique order');$sorted=$ids;sort($sorted,SORT_NUMERIC);check($ids===$sorted,'Ascending IDs');
check(listing(['q'=>'SYNTHETIC-HISTORY'])['total']===12,'Literal reference search');
$matches=listing(['q'=>(string)$f['completed'][0]])['items'];
check(in_array($f['completed'][0],array_map('intval',array_column($matches,'delivery_id')),true),'ID search includes exact delivery');
foreach($matches as $match)check((int)$match['delivery_id']===$f['completed'][0] || str_contains((string)$match['related_reference'],(string)$f['completed'][0]),'Only exact IDs or matching references');
foreach(["' OR 1=1 --",'%','_','FOREIGN-SECRET'] as $q){$literal=listing(['q'=>$q]);foreach($literal['items'] as $row)check(str_contains((string)$row['related_reference'],$q) || (string)$row['delivery_id']===$q,'Search characters are literal');$s=$db->prepare('SELECT COUNT(*) FROM deliveries WHERE area_id=1 AND LOCATE(?,COALESCE(related_reference,\'\'))>0');$s->execute([$q]);check($literal['total']===(int)$s->fetchColumn(),'Literal search matches persisted scoped total');}
check(listing(['personnel_id'=>(string)$f['ids']['driver_foreign']])['total']===0,'Foreign personnel filter does not widen area');
check(listing(['vehicle_id'=>(string)$f['vehicles']['foreign']])['total']===0,'Foreign vehicle filter does not widen area');
check(listing(['view'=>'history','from'=>$f['date'],'to'=>$f['date']])['total']===12,'Scheduled date inclusive bounds');
check(listing(['view'=>'active','status'=>'delivered'])['total']===0,'Combined filters intersect');
foreach(['return_requests','delivery_type','equipment_reference','failed_alerts'] as $cap)check($active['capabilities'][$cap]===false,'Unsupported capability '.$cap);
check($active['capabilities']['late_alerts']===DeliveryAlertPolicy::mappingsApproved(),'Late capability follows explicit mapping configuration');
foreach([['view'=>'returns'],['type'=>'return'],['type'=>'outbound']] as $q)rejects(fn()=>listing($q),409);
foreach([['view'=>[]],['status'=>'failed'],['sort'=>'delivery_id; DROP TABLE users'],['direction'=>'DESC;'],['from'=>'2026-02-30'],['from'=>'2026-12-02','to'=>'2026-12-01'],['to'=>'9999-12-31'],['personnel_id'=>'-1'],['vehicle_id'=>'1 OR 1=1'],['q'=>str_repeat('x',101)]] as $q)rejects(fn()=>listing($q),422);
check((int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===$before,'Read queries do not emit guessed alerts');
function req(string $path,int $status,string $cookie='',?array $body=null):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:18106/backend/api'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
 $raw=curl_exec($c);$actual=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Owned isolated HTTP server');check($actual===$status,$path.' expected '.$status.' got '.$actual.' '.$raw);
 return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers];
}
function login(string $key):string{$role=str_starts_with($key,'manager_')?'area_manager':$key;$r=req('/auth/login',200,'',['email'=>$key.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new LogicException('No session');}
$path='/area-manager/deliveries';req($path,401);
foreach(['admin','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $role){$c=login($role);req($path.'?view=history',403,$c);req('/auth/logout',200,$c,[]);}
$c=login('area_manager');
foreach(['all','active','history'] as $view){$r=req($path.'?view='.$view.'&area_id=2',200,$c)['data'];foreach($r['items'] as $d)check(!str_contains((string)$d['related_reference'],'FOREIGN'),'Forged area cannot leak delivery');foreach($r['filter_options']['personnel'] as $p)check((int)$p['user_id']!==$f['ids']['driver_foreign'],'Options scoped');}
foreach(['view=returns','type=return'] as $q)req($path.'?'.$q,409,$c);
foreach(['view[]=active','sort=bad','view=history&status=failed','from=2026-02-30','vehicle_id=-1','personnel_id[]=1','direction=bad'] as $q)req($path.'?'.$q,422,$c);
req($path.'?q='.rawurlencode("' OR 1=1 --"),200,$c);
req($path.'/'.$f['foreign'][0].'/available-personnel?scheduled_at=2095-01-01T10:00&scheduled_end_at=2095-01-01T11:00',404,$c);
$id=$f['pending'][0];$body=['delivery_personnel_id'=>$f['ids']['driver_two'],'vehicle_id'=>$f['vehicles']['peer'],'scheduled_at'=>'2095-01-01T10:00','scheduled_end_at'=>'2095-01-01T11:00','expected_version'=>0];
req($path.'/'.$id.'/assign',200,$c,$body);$body['expected_version']=1;check(req($path.'/'.$id.'/assign',200,$c,$body)['data']['changed']===false,'Duplicate assignment is idempotent');$body['expected_version']=0;req($path.'/'.$id.'/assign',409,$c,$body);
req($path.'/'.$id.'/status',422,$c,['status'=>'failed','expected_version'=>1]);
$foreign=login('manager_foreign');$rows=req($path.'?view=all',200,$foreign)['data'];check($rows['total']===4,'Foreign manager sees own area only');
$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$f['ids']['area_manager']]);
try{req($path,403,$c);}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids']['area_manager']]);}
req($path,401,$c);$c=login('area_manager');req('/auth/logout',200,$c,[]);req($path,401,$c);
echo "PASS: $checks Week 6 real model/HTTP/filter/history/authorization/idempotency checks. Return/failed integration BLOCKED; late capability follows explicit configuration.\n";
