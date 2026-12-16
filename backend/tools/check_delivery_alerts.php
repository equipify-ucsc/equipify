<?php
/** Isolated CLI checker only. No OS task registration, production access or mail. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../services/DeliveryLateAlertService.php';
foreach(['APP_ENV','EQUIPIFY_ENV'] as $key)if(in_array(strtolower((string)getenv($key)),['prod','production'],true))throw new RuntimeException('Production execution is not authorized.');
$metadata=__DIR__.'/../../tmp/week6-fixture.json';
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents($metadata)),true,512,JSON_THROW_ON_ERROR);
$tmp=realpath(__DIR__.'/../../tmp');$dir=realpath($f['datadir']??'');
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']??'') || !$dir || !$tmp || !str_starts_with(strtolower($dir),strtolower($tmp.DIRECTORY_SEPARATOR)))throw new RuntimeException('Owned isolated fixture required.');
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');putenv('EQUIPIFY_SENDMAIL_EXE=');
$db=getDbConnection();$identity=$db->query('SELECT DATABASE(),@@port,@@datadir')->fetch(PDO::FETCH_NUM);
if($identity[0]!==$f['database'] || (int)$identity[1]!==13307 || realpath($identity[2])!==$dir)throw new RuntimeException('Wrong database identity.');
$watch=in_array('--watch',$argv,true);$cycles=0;
do{
    $current=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents($metadata)),true,512,JSON_THROW_ON_ERROR);
    if(($current['database']??null)!==$f['database'] || realpath($current['datadir']??'')!==$dir){echo "Stopped: isolated fixture was replaced.\n";break;}
    try{$summary=DeliveryLateAlertService::sweep();echo json_encode(['time'=>gmdate('c'),'result'=>$summary],JSON_THROW_ON_ERROR)."\n";}
    catch(Throwable $e){fwrite(STDERR,"Delivery checker failed; transaction rolled back. Retry after inspecting isolated logs.\n");if(!$watch)exit(1);}
    $cycles++;
    if($watch)sleep(30);
}while($watch);
