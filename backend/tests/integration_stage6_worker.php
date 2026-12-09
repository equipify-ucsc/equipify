<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage6-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic fixture required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);require __DIR__.'/../core/ListQuery.php';require __DIR__.'/../models/MessageModel.php';
$db=getDbConnection();if(!str_contains(str_replace('\\','/',$db->query('SELECT @@datadir')->fetchColumn()),'/tmp/'))throw new RuntimeException('Temporary server required');
$j=json_decode(base64_decode($argv[1]),true,512,JSON_THROW_ON_ERROR);$ids=$f['ids'];$cid=(int)$f['stage6_conversation'];
try{
 switch($j['op']){
 case 'hold':$db->beginTransaction();$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$j['status'],$ids[$j['role']]]);echo "READY\n";flush();fgets(STDIN);$db->commit();$result=['committed'=>true];break;
 case 'restore':$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids[$j['role']]]);$result=['restored'=>true];break;
 case 'send':$result=MessageModel::insert($ids['customer'],$cid,'Stage6 race','customer',$j['key']);break;
 case 'read':$result=MessageModel::messages($ids['customer'],$cid,1,12,null,'customer');break;
 case 'pair':
  $pair=[];foreach(['customer','renting_party'] as $i=>$role){$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute(['race_'.bin2hex(random_bytes(6)).'@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),$role,'Stage6 race '.$role,'078'.random_int(1000000,9999999)]);$pair[$role]=(int)$db->lastInsertId();}$result=$pair;break;
 case 'start':$result=MessageModel::startConversation($j['id'],$j['role'],$j['target']);break;
 case 'counts':$result=['messages'=>(int)$db->query('SELECT COUNT(*) FROM messages')->fetchColumn(),'notifications'=>(int)$db->query("SELECT COUNT(*) FROM notifications WHERE type='message'")->fetchColumn()];break;
 default:throw new RuntimeException('Unknown worker operation');
 }
 echo 'RESULT '.json_encode($result)."\n";
}catch(DomainException $e){echo 'REJECT '.$e->getCode()."\n";}
