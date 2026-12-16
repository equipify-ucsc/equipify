<?php
/** Reproduces stale precheck writes on disposable schema, then verifies rollback. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();require __DIR__.'/../models/JobModel.php';require __DIR__.'/../models/JobBidModel.php';require __DIR__.'/../models/JobDeclineModel.php';require __DIR__.'/../services/JobHiringService.php';
$f=week4Fixture();$db=getDbConnection();$ids=$f['ids'];$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
$db->prepare('INSERT INTO customers(user_id,billing_address) VALUES(?,?)')->execute([$ids['customer'],'Synthetic']);
$db->prepare('INSERT INTO freelance_workers(user_id,verification_status) VALUES(?,?)')->execute([$ids['freelance_worker'],'verified']);
$data=['title'=>'Synthetic atomic','equipment'=>'Synthetic','description'=>null,'district'=>'Colombo','site'=>'Synthetic','start_date'=>'2098-01-01','end_date'=>'2098-01-02','budget_lkr'=>'100.00'];
$id=JobModel::insert($ids['customer'],$data,true);$before=JobModel::findPublished($id);check($before['status']==='open','Controller precheck sees open');
check(JobHiringService::cancel($id,$ids['customer']),'Other transaction closes job');
try{JobBidModel::insert($id,$ids['freelance_worker'],'90.00',null);throw new LogicException('FAILED stale bid inserted after cancellation');}catch(DomainException $e){check($e->getCode()===409,'Stale bid rejected at commit boundary');}
check(!$db->inTransaction() && !JobBidModel::existsFor($id,$ids['freelance_worker']),'Rejected bid leaves no row/owned transaction');
try{JobDeclineModel::insert($id,$ids['freelance_worker']);throw new LogicException('FAILED stale decline inserted');}catch(DomainException $e){check($e->getCode()===409,'Stale decline rejected');}
$id=JobModel::insert($ids['customer'],$data,true);$bid=JobBidModel::insert($id,$ids['freelance_worker'],'90.00',null);
try{JobDeclineModel::insert($id,$ids['freelance_worker']);throw new LogicException('FAILED simultaneous bid/decline allowed');}catch(DomainException $e){check($e->getCode()===409,'Bid prevents competing decline');}
$state=JobModel::findForCustomer($id,$ids['customer']);
check(!JobHiringService::hire($id,$ids['customer'],['bid_id'=>999999999,'worker_id'=>$ids['freelance_worker']]),'Invalid bid returns false');
check(JobModel::findForCustomer($id,$ids['customer'])['status']===$state['status'] && JobBidModel::findForJob($bid,$id)['status']==='submitted','Failed hire rolls back job and bids');
$db->exec("CREATE TRIGGER week9_fail_winner BEFORE UPDATE ON job_bids FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic winner failure'");
try{try{JobHiringService::hire($id,$ids['customer'],['bid_id'=>$bid,'worker_id'=>$ids['freelance_worker']]);throw new LogicException('Expected failure');}catch(PDOException $e){check(!$db->inTransaction(),'Thrown hire rollback closes owned transaction');}}finally{$db->exec('DROP TRIGGER week9_fail_winner');}
check(JobModel::findForCustomer($id,$ids['customer'])['status']==='open' && JobBidModel::findForJob($bid,$id)['status']==='submitted','Persistence failure preserves open and submitted');
$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$ids['freelance_worker']]);$id=JobModel::insert($ids['customer'],$data,true);
try{JobBidModel::insert($id,$ids['freelance_worker'],'90.00',null);throw new LogicException('FAILED revoked bidder inserted');}catch(DomainException $e){check($e->getCode()===403,'Revoked bidder revalidated under lock');}
echo "PASS: $checks Week 9 stale-bid/decline/actor/atomic-hire/rollback checks\n";
