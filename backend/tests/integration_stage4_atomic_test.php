<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$fixture=json_decode(file_get_contents(__DIR__.'/../../tmp/week4-active.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$fixture['database']))throw new RuntimeException('Synthetic fixture required');
putenv('EQUIPIFY_DB_NAME='.$fixture['database']);$db=getDbConnection();
$owned=json_decode(file_get_contents(__DIR__.'/../../tmp/integration-stage4-db.json'),true,512,JSON_THROW_ON_ERROR);
if(!$owned['owned'] || realpath($owned['datadir'])!==realpath($db->query('SELECT @@datadir')->fetchColumn()))throw new RuntimeException('Wrong isolated datadir');
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$label);$checks++;}
// Audit failure must be as atomic as notification failure, including resource release.
require_once __DIR__.'/../models/DeliveryModel.php';
$manager=(int)$fixture['ids']['area_manager'];
$driver=(int)$fixture['ids']['driver_two'];
$testDelivery=week4Delivery($manager);
$vehicle=(int)$fixture['vehicles']['peer'];
$notificationBefore=(int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$auditBefore=(int)$db->query('SELECT COUNT(*) FROM delivery_actions')->fetchColumn();
$db->exec("CREATE TRIGGER stage4_audit_fail BEFORE INSERT ON delivery_actions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try { DeliveryModel::assignPersonnel($manager,$testDelivery,$driver,'2097-01-01T10:00','2097-01-01T11:00',0,$vehicle); throw new LogicException('Expected audit failure'); }
catch (PDOException $e) { check(!$db->inTransaction(),'audit failure rolls back transaction'); }
$db->exec('DROP TRIGGER stage4_audit_fail');
$actual=$db->query('SELECT * FROM deliveries WHERE delivery_id='.$testDelivery)->fetch();
check($actual['delivery_personnel_id']===null && $actual['vehicle_id']===null && (int)$actual['assignment_version']===0,'audit failure rolls back assignment and version');
check((int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===$notificationBefore,'audit failure creates no notification');
check((int)$db->query('SELECT COUNT(*) FROM delivery_actions')->fetchColumn()===$auditBefore,'audit failure creates no history');
DeliveryModel::assignPersonnel($manager,$testDelivery,$driver,'2097-01-01T10:00','2097-01-01T11:00',0,$vehicle);
$db->exec("CREATE TRIGGER stage4_cancel_audit_fail BEFORE INSERT ON delivery_actions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic cancellation audit failure'");
try { DeliveryModel::cancel($manager,$testDelivery,1,'Synthetic cancellation'); throw new LogicException('Expected cancellation audit failure'); }
catch (PDOException $e) { check(!$db->inTransaction(),'cancellation audit failure rolls back'); }
$db->exec('DROP TRIGGER stage4_cancel_audit_fail');
$actual=$db->query('SELECT * FROM deliveries WHERE delivery_id='.$testDelivery)->fetch();
check($actual['status']==='assigned' && (int)$actual['assignment_version']===1,'failed cancellation retains assignment/version');
check($db->query('SELECT status FROM vehicles WHERE vehicle_id='.$vehicle)->fetchColumn()==='in_use','failed cancellation retains vehicle reservation');
DeliveryModel::cancel($manager,$testDelivery,1,'Successful synthetic cleanup');
check($db->query('SELECT status FROM deliveries WHERE delivery_id='.$testDelivery)->fetchColumn()==='cancelled','successful retry cancels persisted delivery');
echo "PASS: $checks Stage 4 audit failure/rollback and cancellation retry checks.\n";
