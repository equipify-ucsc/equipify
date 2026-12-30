<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/week4_fixture.php';
require __DIR__.'/../models/OperationsModel.php';
require __DIR__.'/../models/DeliveryModel.php';

$fixture = week4Fixture();
$db = getDbConnection();
foreach (['week4_delivery_personnel_assignment',
    'week5_complaint_classification.pending','week5_complaint_workflow.pending',
    'week5_account_sanctions.pending','week5_sanction_status_compatibility.pending',
    'week6_operations'] as $migration)
    $db->exec(file_get_contents(__DIR__."/../../schema/$migration.sql"));
putenv('EQUIPIFY_MAIL_TRANSPORT=file');
putenv('EQUIPIFY_MAIL_FROM=test@example.test');
putenv('EQUIPIFY_MAIL_DIRECTORY='.__DIR__.'/../../tmp/'.$fixture['database']);
$ids = $fixture['ids'];
$manager = $ids['area_manager'];
$other = $ids['manager_foreign'];
$tech = $ids['maintenance_tech'];
$customer = $ids['customer'];
$owner = $ids['renting_party'];
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function rejects(callable $call, int $code): void {
    try { $call(); } catch (DomainException $e) { check($e->getCode()===$code,$e->getMessage()); return; }
    throw new RuntimeException("Expected rejection $code");
}
$db->exec("INSERT INTO customers(user_id,billing_address) VALUES ($customer,'Test');
    INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district)
        VALUES ($owner,'Synthetic','T001','Depot','Colombo');
    INSERT INTO equipment(owner_id,type_id,title,condition_grade,district,address,daily_rate_lkr)
        VALUES ($owner,1,'Test machine','good','Colombo','Depot',100);
    INSERT INTO maintenance_techs(user_id,registered_by,area_id) VALUES ($tech,$manager,1);
    INSERT INTO maintenance_requests(requested_by,equipment_id,title) VALUES ($owner,1,'Inspect motor');
    INSERT INTO complaints(complainant_id,complainant_role,against_role,against_user_id,category,subject,description)
        VALUES ($customer,'customer','renting_party',$owner,'Equipment','Test issue','Private details');
    INSERT INTO rentals(customer_id,equipment_id,start_date,end_date,logistics,return_logistics,delivery_address,
        delivery_district,onsite_contact_name,onsite_contact_phone,daily_rate_lkr,rental_fee_lkr,total_lkr,status)
        VALUES ($customer,1,CURDATE(),CURDATE()+INTERVAL 1 DAY,'platform_delivery','platform_return',
        'Site','Colombo','Test','0771234567',100,200,200,'active')");
check(!OperationsModel::maintenance($manager)['items'],'Unmapped request');
rejects(fn()=>OperationsModel::mapDistrict(1,'Colomobo',false),422);
OperationsModel::mapDistrict(1,'Colombo',false);
check(!OperationsModel::complaints($manager),'Private complaint');
OperationsModel::routeComplaint(1,0,1);
rejects(fn()=>OperationsModel::routeComplaint(1,0,2),409);
check(!OperationsModel::complaints($other),'Foreign complaints');
$summary = OperationsModel::complaints($manager)[0];
check($summary['subject']==='Test issue' && !isset($summary['description']),'Summary fields');
rejects(fn()=>OperationsModel::assign($manager,1,$tech,0),409);
$db->exec("INSERT INTO maintenance_tech_categories(user_id,category_id) VALUES ($tech,1)");
rejects(fn()=>OperationsModel::assign($other,1,$tech,0),404);
check(OperationsModel::assign($manager,1,$tech,0)['mail_accepted'],'File email');
$mail = glob(getenv('EQUIPIFY_MAIL_DIRECTORY').'/*.eml');
check(count($mail)===1 && str_contains(file_get_contents($mail[0]),'To: maintenance_tech@week4.test'), 'Technician email captured');
rejects(fn()=>OperationsModel::assign($manager,1,$tech,0),409);
check(!OperationsModel::returns($other),'Foreign return');
rejects(fn()=>OperationsModel::dispatch($other,1),409);
$id = OperationsModel::dispatch($manager,1)['delivery_id'];
rejects(fn()=>OperationsModel::dispatch($manager,1),409);
check(DeliveryModel::listing(1,1,10,'',['view'=>'returns'])['total']===1,'Return board');
$driver = $ids['delivery_personnel'];
$db->exec("UPDATE deliveries SET status='in_transit',vehicle_id=1,delivery_personnel_id=$driver,
    scheduled_at=NOW(),scheduled_end_at=NOW()+INTERVAL 1 HOUR WHERE delivery_id=$id");
rejects(fn()=>DeliveryModel::transition($other,$id,0,'failed'),404);
DeliveryModel::transition($manager,$id,0,'failed');
rejects(fn()=>DeliveryModel::transition($manager,$id,0,'failed'),409);
check(DeliveryModel::listing(1,1,10,'',['view'=>'history','status'=>'failed'])['total']===1,'Failed history');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE title='Delivery failed'")->fetchColumn()===3,'Manager and driver alerts');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id=$other")->fetchColumn()===0,'Alert isolation');
check(NotificationModel::unreadCount($manager)===1,'Manager sees failure');
$db->exec("UPDATE area_managers SET area_id=2 WHERE user_id=$manager");
check(NotificationModel::unreadCount($manager)===0,'Reassigned manager cannot see failure');
$db->exec("UPDATE area_managers SET area_id=1 WHERE user_id=$manager");
// Leave one open task and one pickup for the isolated browser test.
$db->exec("INSERT INTO maintenance_requests(requested_by,equipment_id,title) VALUES ($owner,1,'Check motor');
    INSERT INTO rentals(customer_id,equipment_id,start_date,end_date,logistics,return_logistics,delivery_address,
        delivery_district,onsite_contact_name,onsite_contact_phone,daily_rate_lkr,rental_fee_lkr,total_lkr,status)
        VALUES ($customer,1,CURDATE(),CURDATE()+INTERVAL 1 DAY,'platform_delivery','platform_return',
        'Site two','Colombo','Test','0771234567',100,200,200,'overdue')");
// Keep an assignable trip and a reservation ready to start for the live board.
week4Delivery($manager);
$reservation = week4Delivery($manager);
$tomorrow = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('Asia/Colombo'));
DeliveryModel::assignPersonnel($manager, $reservation, $driver, $tomorrow->format('Y-m-d\TH:i'),
    $tomorrow->modify('+1 hour')->format('Y-m-d\TH:i'), 0, $fixture['vehicles']['first']);
$db->prepare('UPDATE deliveries SET scheduled_at=NOW()-INTERVAL 5 MINUTE,
    scheduled_end_at=NOW()+INTERVAL 2 HOUR WHERE delivery_id=?')->execute([$reservation]);
check(DeliveryModel::listing(1,1,10,'',['view'=>'active'])['total']===1,'Active reservation');
echo "PASS operations on ".$fixture['database']."\n";
