<?php
/** Synthetic analytics scenario; isolated Week 4 safety/temporary-datadir guards are mandatory. */
declare(strict_types=1);
require_once __DIR__.'/week4_fixture.php';
function week8Fixture(): array
{
    week4Safety();
    $probe=new PDO('mysql:host=127.0.0.1;port=13307;charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $directory=realpath((string)$probe->query('SELECT @@datadir')->fetchColumn()); $tmp=realpath(__DIR__.'/../../tmp');
    if(!$directory || !str_starts_with(strtolower(str_replace('\\','/',$directory)),strtolower(str_replace('\\','/',$tmp)).'/'))throw new RuntimeException('Week 8 requires a database datadir inside this workspace tmp.');
    $probe=null;
    $f=week4Fixture(); $db=getDbConnection(); $ids=$f['ids'];
    // Explicit, previously approved isolated complaint upgrades only; not migration discovery.
    foreach(['week5_complaint_classification.pending.sql','week5_complaint_workflow.pending.sql'] as $file) $db->exec(file_get_contents(__DIR__.'/../../schema/'.$file));
    $today=(string)$db->query('SELECT CURDATE()')->fetchColumn();
    $yesterday=(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    $tomorrow=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $db->prepare("UPDATE delivery_personnel SET license_expiry='2099-12-31' WHERE user_id=?")->execute([$ids['driver_expired']]);
    $delivery=$db->prepare('UPDATE deliveries SET scheduled_at=?,delivery_personnel_id=?,vehicle_id=? WHERE delivery_id=?');
    $scenarios=[
        ['assigned',$today.' 00:00:00',$ids['delivery_personnel'],$f['vehicles']['first'],1],
        ['in_transit',$today.' 23:59:59',$ids['delivery_personnel'],$f['vehicles']['first'],1],
        ['pending',$tomorrow.' 00:00:00',$ids['driver_two'],$f['vehicles']['peer'],1],
        ['delivered',$yesterday.' 23:59:59',null,$f['vehicles']['first'],1],
        ['cancelled',$today.' 12:00:00',null,null,1],
        ['in_transit',$today.' 10:00:00',$ids['driver_foreign'],$f['vehicles']['foreign'],2],
        ['pending',null,null,null,1],
    ];
    foreach($scenarios as [$status,$start,$driver,$vehicle,$area]) {
        $id=week4Delivery($area===1?$ids['area_manager']:$ids['manager_foreign'],$area,$status);
        $delivery->execute([$start,$driver,$vehicle,$id]);
    }
    $complaint=$db->prepare("INSERT INTO complaints(complainant_id,complainant_role,against_user_id,against_role,category,subject,description,status,created_at) VALUES(?,'customer',?,'renting_party','Other','Synthetic analytics complaint','Synthetic private complaint body',?,?)");
    foreach(['open','open','under_review','escalated','resolved','dismissed'] as $i=>$state) $complaint->execute([$ids['customer'],$ids['renting_party'],$state,$i===0?$yesterday.' 23:59:59':$today.' 00:00:00']);
    $doc=$db->prepare("INSERT INTO credential_docs(user_id,doc_type,file_url,verification_status,submitted_at,verified_at) VALUES(?,'nic','synthetic-not-a-real-document.pdf',?,?,?)");
    foreach(['pending','pending','verified','rejected'] as $state) $doc->execute([$ids['customer'],$state,$today.' 00:00:00',$state==='verified'?$today.' 01:00:00':null]);
    $db->exec("INSERT INTO areas(name) VALUES('Week 8 empty synthetic area')"); $emptyArea=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,'area_manager',?,'0779900099')")->execute(['manager_empty@week8.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'Synthetic empty manager']);
    $f['ids']['manager_empty']=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO area_managers(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$f['ids']['manager_empty'],$ids['admin'],$emptyArea]);
    $db->prepare('UPDATE areas SET name=? WHERE area_id=1')->execute(['Synthetic <img src=x onerror=window.W8_XSS=1> area']);
    $f['today']=$today; $f['empty_area']=$emptyArea; $f['datadir']=realpath($db->query('SELECT @@datadir')->fetchColumn());
    return $f;
}
