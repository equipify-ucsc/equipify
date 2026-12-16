<?php
declare(strict_types=1);
require __DIR__.'/../services/DeliveryAlertPolicy.php';
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
$zone=new DateTimeZone('Asia/Colombo');$deadline='2030-01-01 12:00:00';
putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES');
check(DeliveryAlertPolicy::graceMinutes()===30,'Approved default grace');
foreach(DeliveryAlertPolicy::UNFINISHED as $status){
 foreach(['12:29:59'=>false,'12:30:00'=>true,'12:30:01'=>true] as $time=>$expected){$r=DeliveryAlertPolicy::evaluate($deadline,$status,new DateTimeImmutable('2030-01-01 '.$time,$zone));check($r['is_late']===$expected,'Inclusive boundary '.$status.' '.$time);}
}
foreach(['delivered','cancelled','failed','completed','unknown'] as $status)check(!DeliveryAlertPolicy::evaluate($deadline,$status,new DateTimeImmutable('2031-01-01',$zone))['is_late'],'No terminal/unknown late alert '.$status);
foreach([null,'','0000-00-00 00:00:00','2030-02-30 12:00:00','2030-01-01','2030-01-01 12:00:00Z',"2030-01-01 12:00:00\n"] as $bad){$r=DeliveryAlertPolicy::evaluate($bad,'assigned',new DateTimeImmutable('2031-01-01',$zone));check(!$r['is_late']&&$r['deadline_label']==='Deadline unavailable','No guessed deadline');}
check(DeliveryAlertPolicy::evaluate($deadline,'assigned',new DateTimeImmutable('2030-01-01T07:00:00Z'))['is_late'],'UTC clock equals Colombo boundary');
$overnight=DeliveryAlertPolicy::evaluate('2030-01-01 23:50:00','in_transit',new DateTimeImmutable('2030-01-02 00:20:00',$zone));check($overnight['is_late']&&$overnight['late_at']==='2030-01-02 00:20:00','Grace across date boundary');
putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES=45');check(!DeliveryAlertPolicy::evaluate($deadline,'assigned',new DateTimeImmutable('2030-01-01 12:30:00',$zone))['is_late'],'Configured grace');
putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES=0');check(DeliveryAlertPolicy::evaluate($deadline,'assigned',new DateTimeImmutable($deadline,$zone))['is_late'],'Zero configured grace');
foreach(['-1','abc','30.5','99999999'] as $value){putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES='.$value);try{DeliveryAlertPolicy::graceMinutes();throw new LogicException('Bad configuration accepted');}catch(RuntimeException $e){check(true,'Bad grace rejected');}}
putenv('EQUIPIFY_DELIVERY_GRACE_MINUTES');putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE');putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE');
check(!DeliveryAlertPolicy::mappingsApproved(),'Unapproved mappings fail closed');
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by');
$row=['status'=>'assigned','scheduled_at'=>'2030-01-01 11:00:00','scheduled_end_at'=>$deadline];
check(DeliveryAlertPolicy::forRecord($row,new DateTimeImmutable('2031-01-01',$zone))['is_late'],'Explicitly approved existing mappings');
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=disabled');check(!DeliveryAlertPolicy::forRecord($row,new DateTimeImmutable('2031-01-01',$zone))['is_late'],'Unmapped source disabled');putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');
foreach([['scheduled_at'=>null],['scheduled_end_at'=>null],['scheduled_at'=>$deadline]] as $override)check(!DeliveryAlertPolicy::forRecord(array_replace($row,$override),new DateTimeImmutable('2031-01-01',$zone))['is_late'],'No incomplete/corrupt schedule');
$a=DeliveryAlertPolicy::eventKey(1,$deadline);check($a===DeliveryAlertPolicy::eventKey(1,$deadline),'Stable occurrence key');check($a!==DeliveryAlertPolicy::eventKey(1,'2030-01-01 13:00:00'),'New deadline occurrence key');check($a!==DeliveryAlertPolicy::eventKey(2,$deadline),'Separate delivery keys');
echo "PASS: $checks approved-rule grace/deadline/terminal/timezone/configuration checks; no database writes.\n";
