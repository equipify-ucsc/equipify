<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';putenv('EQUIPIFY_DB_PORT=13307');week4Safety();
require __DIR__.'/../models/DeliveryModel.php';require __DIR__.'/../models/DeliveryPersonnelModel.php';require __DIR__.'/../models/MessageModel.php';require __DIR__.'/../services/ProfileMutationService.php';
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week7-test-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))exit(2);putenv('EQUIPIFY_DB_NAME='.$f['database']);
$db=getDbConnection();if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))exit(2);
$job=json_decode($argv[1]??'',true,512,JSON_THROW_ON_ERROR);$ids=$f['ids'];echo "READY\n";flush();fgets(STDIN);
try{
 if($job['mode']==='availability')$data=DeliveryPersonnelModel::updateAvailability($ids['area_manager'],$ids[$job['driver']],'unavailable','available');
 elseif($job['mode']==='assign')$data=DeliveryModel::assignPersonnel($ids['area_manager'],$f['race_delivery'],$ids['delivery_personnel'],'2095-02-01T10:00','2095-02-01T11:00',0,$f['vehicles']['first']);
 elseif($job['mode']==='preference')$data=ProfileMutationService::run($ids['customer'],'customer',static fn(array $a)=>NotificationModel::saveMessagePreference($ids['customer'],$job['enabled'],$job['version']));
 elseif($job['mode']==='message')$data=MessageModel::insert($ids['delivery_personnel'],$f['thread'],'Synthetic preference race','delivery_personnel',str_repeat('e',64));
 else throw new LogicException('Unknown worker mode');
 echo json_encode(['status'=>200,'data'=>$data],JSON_THROW_ON_ERROR)."\n";
}catch(DomainException $e){echo json_encode(['status'=>$e->getCode()],JSON_THROW_ON_ERROR)."\n";}
