<?php
declare(strict_types=1);
// Explicit test contract; does not enable these mappings in application processes.
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');
putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by');
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../models/DeliveryModel.php';
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week6-alert-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))exit(2);
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');putenv('EQUIPIFY_SENDMAIL_EXE=');
$db=getDbConnection();if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))exit(2);
$mode=$argv[1]??'';$id=(int)($argv[2]??0);
echo "READY\n";flush();fgets(STDIN);
if($mode==='check')$result=DeliveryLateAlertService::check($id);
elseif($mode==='cancel')$result=DeliveryModel::cancel($f['ids']['area_manager'],$id,0,'Synthetic cancellation race');
elseif($mode==='complete')$result=DeliveryModel::transition($f['ids']['area_manager'],$id,0,'delivered');
else throw new LogicException('Unknown test action');
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
