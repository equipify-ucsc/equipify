<?php
/** Evidence for existing semantics, not approval of deadline/recipient mappings. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';
week4Safety();
require __DIR__.'/../models/DeliveryModel.php';
$f=week4Fixture();$db=getDbConnection();
$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week4_delivery_personnel_assignment.sql'));
$checks=0;
function check(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function record(int $id):array {global $db;$s=$db->prepare('SELECT * FROM deliveries WHERE delivery_id=?');$s->execute([$id]);return $s->fetch();}
function rejected(callable $call,int $code):void {try{$call();}catch(DomainException $e){check($e->getCode()===$code,'Expected denial '.$code);return;}throw new RuntimeException('Expected denial');}
$m=$f['ids']['area_manager'];$peer=$f['ids']['manager_peer'];$driver=$f['ids']['delivery_personnel'];$v=$f['vehicles']['first'];
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Colombo'));
$start=$now->modify('+2 days')->format('Y-m-d\TH:i');$end=$now->modify('+2 days +1 hour')->format('Y-m-d\TH:i');
$id=week4Delivery($m);
$first=DeliveryModel::assignPersonnel($m,$id,$driver,$start,$end,0,$v);
check((int)$first['delivery']['assigned_by']===$m,'Initial assignment records its actor');
$same=DeliveryModel::assignPersonnel($peer,$id,$driver,$start,$end,1,$v);
check(!$same['changed'],'Peer identical assignment is idempotent');
check((int)$same['delivery']['assigned_by']===$m,'No-op by peer does not transfer assigned_by');
$changed=DeliveryModel::assignPersonnel($peer,$id,$f['ids']['driver_two'],$start,$end,1,$v);
check($changed['changed'],'Peer in same area can reassign');
check((int)$changed['delivery']['assigned_by']===$peer,'Changed reservation records latest assignment actor, not immutable creator');
check((int)$changed['delivery']['area_id']===1,'Resource reassignment does not change operational area');
rejected(fn()=>DeliveryModel::assignPersonnel($f['ids']['manager_foreign'],$id,$driver,$start,$end,2,$v),404);
// Explicit synthetic schedule changes make the real lifecycle executable now.
$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$now->modify('-5 minutes')->format('Y-m-d H:i:s'),$now->modify('+5 minutes')->format('Y-m-d H:i:s'),$id]);
$started=DeliveryModel::transition($m,$id,2,'in_transit');
check($started['delivery']['status']==='in_transit','Other current-area manager can start');
check((int)$started['delivery']['assigned_by']===$peer,'Starting actor does not become assigned_by');
$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$now->modify('-3 hours')->format('Y-m-d H:i:s'),$now->modify('-2 hours')->format('Y-m-d H:i:s'),$id]);
$done=DeliveryModel::transition($m,$id,3,'delivered');
check($done['delivery']['status']==='delivered','Completion after reservation end remains legal');
check((int)$done['delivery']['assigned_by']===$peer,'Completion actor does not become assigned_by');
$audit=$db->prepare('SELECT actor_user_id FROM delivery_actions WHERE delivery_id=? AND new_status=? ORDER BY action_id DESC LIMIT 1');$audit->execute([$id,'delivered']);
check((int)$audit->fetchColumn()===$m,'Lifecycle actor is separately audited');
$expired=week4Delivery($m);DeliveryModel::assignPersonnel($m,$expired,$driver,$start,$end,0,$v);
$db->prepare('UPDATE deliveries SET scheduled_at=?,scheduled_end_at=? WHERE delivery_id=?')->execute([$now->modify('-3 hours')->format('Y-m-d H:i:s'),$now->modify('-2 hours')->format('Y-m-d H:i:s'),$expired]);
rejected(fn()=>DeliveryModel::transition($m,$expired,1,'in_transit'),409);
check(record($expired)['status']==='assigned','Expired reservation does not invent a failed state');
rejected(fn()=>DeliveryModel::transition($m,$expired,1,'failed'),422);
rejected(fn()=>DeliveryModel::queryOptions(['view'=>'returns']),409);
// A manager without fleet records may move areas; existing delivery area/actor stay.
$db->prepare("INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,'area_manager',?,?)")->execute(['contract-manager@week6.test',password_hash('Synthetic-Only!42',PASSWORD_DEFAULT),'Synthetic contract manager','0779919999']);
$movable=(int)$db->lastInsertId();AreaManagerModel::insert($movable,$f['ids']['admin']);AreaManagerModel::assignArea($movable,1);
$stranded=week4Delivery($movable);AreaManagerModel::assignArea($movable,2);
check(AreaManagerModel::operationalArea($movable)['area_id']===2,'Fleet-free manager can change area');
check((int)record($stranded)['area_id']===1,'Area change does not transfer delivery area');
check((int)record($stranded)['assigned_by']===$movable,'Area change does not transfer assigned_by to a replacement');
check(DeliveryModel::listing(1,1,50,'',['q'=>(string)$stranded])['total']===1,'Delivery remains visible to original operational area');
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE');putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE');
check(!DeliveryAlertPolicy::mappingsApproved()&&!DeliveryLateAlertService::supported(),'Unproven mappings keep late activation disabled');
echo "PASS: $checks real Week 6 reservation/assignment/area/lifecycle contract evidence checks; no deadline or current alert owner inferred.\n";
