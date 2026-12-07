<?php
/** Extends only the separately named Week 7 synthetic fixture. No external communications. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../tests/week4_fixture.php';week4Safety();
require __DIR__.'/../services/MaintenanceTechRegistrationService.php';
require __DIR__.'/../models/ComplaintActionModel.php';
require __DIR__.'/../services/ProfileMutationService.php';
require __DIR__.'/../core/Upload.php';
$path=__DIR__.'/../../tmp/week7-fixture.json';
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents($path)),true,512,JSON_THROW_ON_ERROR);
$tmp=realpath(__DIR__.'/../../tmp');$dir=realpath($f['datadir']??'');
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']??'') || !$tmp || !$dir || !str_starts_with(strtolower($dir),strtolower($tmp.DIRECTORY_SEPARATOR)))throw new RuntimeException('Workspace isolated fixture required.');
putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');putenv('EQUIPIFY_SENDMAIL_EXE=');
$db=getDbConnection();$identity=$db->query('SELECT DATABASE(),@@port,@@datadir')->fetch(PDO::FETCH_NUM);
if($identity[0]!==$f['database'] || (int)$identity[1]!==13307 || realpath($identity[2])!==$dir)throw new RuntimeException('Wrong isolated database.');
$storage=$tmp.'/week7-storage/'.$f['database'];if(!is_dir($storage))mkdir($storage,0700,true);putenv('EQUIPIFY_REVIEW_STORAGE='.$storage);
if(!NotificationModel::preferencesSupported()){
    $present=$db->query("SHOW TABLES LIKE 'notification_preferences'")->fetchColumn();
    if($present)throw new RuntimeException('Partial preference schema requires review.');
    $db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week7_notification_preferences.sql'));
}
if(($f['week7_version']??null)===1){echo "REUSED: Week 7 accounts, profiles, photos, preferences and notices preserved.\n";exit;}
foreach(['week5_complaint_classification.pending.sql','week5_complaint_workflow.pending.sql'] as $i=>$file){
    $supported=$i===0?ComplaintModel::classificationSupported():ComplaintModel::workflowSupported();
    if(!$supported)$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/'.$file));
}
$category=(int)$db->query('SELECT category_id FROM equipment_categories ORDER BY category_id LIMIT 1')->fetchColumn();
foreach(['tech_local','tech_peer','tech_foreign','tech_unavailable'] as $i=>$key){
    $manager=$f['ids'][$key==='tech_foreign'?'manager_foreign':($key==='tech_peer'?'manager_peer':'area_manager')];
    $q=$db->prepare('SELECT user_id FROM users WHERE email=?');$q->execute([$key.'@week7.test']);$id=$q->fetchColumn();
    if(!$id)$id=MaintenanceTechRegistrationService::register(['email'=>$key.'@week7.test','password'=>'Week4-Test-Only!42','full_name'=>'Synthetic '.$key,
        'phone'=>'077995'.str_pad((string)$i,4,'0',STR_PAD_LEFT),'district'=>null,'specialization'=>'Synthetic mechanical service','years_experience'=>3+$i,'category_ids'=>[$category]],$manager);
    $f['ids'][$key]=(int)$id;
    $db->prepare('UPDATE maintenance_techs SET bio=?,availability_status=? WHERE user_id=?')->execute([$key==='tech_peer'?'<img src=x onerror=window.W7_XSS=1> SYNTHETIC literal profile text':'Synthetic technician profile; not a qualification certificate.',$key==='tech_unavailable'?'unavailable':'available',$id]);
}
$db->prepare('UPDATE delivery_personnel SET availability_status=? WHERE user_id=?')->execute(['unavailable',$f['ids']['driver_expired']]);
// Clearly synthetic raster avatars generated from primitive shapes; no real person/photos.
function avatar(string $label):string {
    $raw='';for($y=0;$y<96;$y++){$raw.="\0";for($x=0;$x<96;$x++){
        $head=($x-48)**2+($y-32)**2<14**2;$body=$y>52 && (($x-48)/29)**2+(($y-83)/30)**2<1;
        $raw.=($head||$body)?"\x15\x6d\x60":"\xe4\xef\xeb";
    }}
    $chunk=static fn(string $type,string $bytes):string=>pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',96,96,8,2,0,0,0)).$chunk('IDAT',gzcompress($raw)).$chunk('IEND','');
}
foreach(['delivery_personnel','tech_local'] as $key){
    if(!UserModel::profilePhotoPath($f['ids'][$key]))UserModel::setProfilePhoto($f['ids'][$key],Upload::store(['bytes'=>avatar($key),'ext'=>'png'],'profile-photos'));
}
$f['system_complaints']=[];
for($i=0;$i<3;$i++){
    $id=ComplaintModel::insert($f['ids']['customer'],'customer',$f['ids']['renting_party'],['category'=>'Other','subject'=>'SYNTHETIC Week 7 complaint '.$i,'description'=>'Synthetic complaint workflow only; not a rental damage dispute.'],null);
    if($i===1){ComplaintActionModel::changeStatus($id,'under_review',$f['ids']['admin'],0);ComplaintActionModel::changeStatus($id,'escalated',$f['ids']['admin'],1,'Synthetic escalation for review.');}
    $f['system_complaints'][]=$id;
}
$s=$db->prepare('UPDATE notifications SET is_read=1,read_at=NOW() WHERE user_id=? AND event_key=?');$s->execute([$f['ids']['admin'],'complaint:'.$f['system_complaints'][0].':submitted']);
ProfileMutationService::run($f['ids']['manager_foreign'],'area_manager',static fn(array $a)=>NotificationModel::saveMessagePreference($f['ids']['manager_foreign'],false,0));
$f['week7_version']=1;$f['storage']=realpath($storage);$f['http_port']=18107;
$f['blocked']=['maintenance_workflows','technician_availability_write','damage_disputes','delivery_intake','late_mapping','rental_overdue','m2'];
file_put_contents($path,json_encode($f,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo 'READY: Week 7 synthetic profiles, protected avatars, real complaint/escalation notices and approved message preferences; '.$f['database']."\n";
