<?php
/** Fresh synthetic accounts only; inherits workspace-tmp datadir verification. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week8_fixture.php';
$f=week8Fixture();$db=getDbConnection();$ids=$f['ids'];
$db->prepare('INSERT INTO customers(user_id,company_name,billing_address) VALUES(?,?,?)')->execute([$ids['customer'],'Synthetic Week 9 customer','Synthetic address']);
$db->prepare('INSERT INTO freelance_workers(user_id,verification_status) VALUES(?,?)')->execute([$ids['freelance_worker'],'verified']);
$db->prepare('INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')->execute([$ids['renting_party'],'Synthetic Week 9 provider','W9-ONLY','Synthetic address','Colombo']);
$db->prepare('INSERT INTO maintenance_techs(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$ids['maintenance_tech'],$ids['area_manager'],1]);
foreach(['customer_two'=>'customer','worker_two'=>'freelance_worker'] as $key=>$role){
 $db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone,district) VALUES(?,?,?,?,?,?)')->execute([$key.'@week9.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),$role,'Synthetic '.$key,'077999'.random_int(1000,9999),'Colombo']);
 $ids[$key]=(int)$db->lastInsertId();
 if($role==='customer')$db->prepare('INSERT INTO customers(user_id,company_name,billing_address) VALUES(?,?,?)')->execute([$ids[$key],'Synthetic peer','Synthetic address']);
 else $db->prepare('INSERT INTO freelance_workers(user_id,verification_status) VALUES(?,?)')->execute([$ids[$key],'verified']);
}
$storage=realpath(__DIR__.'/../../tmp').'/week9-storage-'.bin2hex(random_bytes(8));mkdir($storage,0700,true);
$f['ids']=$ids;$f['storage']=$storage;$f['http_port']=18109;
file_put_contents(__DIR__.'/../../tmp/week9-fixture.json',json_encode($f,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo 'READY: '.$f['database'].'; isolated synthetic Week 9 only'.PHP_EOL;
