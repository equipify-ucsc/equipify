<?php
/** Fresh synthetic fixture only. Reuses Week 4 isolation guards, not its mutable metadata. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/week4_fixture.php';
require __DIR__ . '/../models/ComplaintActionModel.php';
$fixture = week4Fixture();
$db = getDbConnection(); $ids = $fixture['ids']; $checks = 0;
function check(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAILED: ' . $label); $checks++; }
function reject(callable $fn, int $code = 0): void {
    try { $fn(); } catch (Throwable $e) { check(!$code || $e->getCode() === $code, 'Expected rejection ' . $code); return; }
    throw new RuntimeException('Expected rejection.');
}
function complaint(): int {
    global $ids;
    return ComplaintModel::insert($ids['customer'], 'customer', $ids['renting_party'], ['category'=>'Other','subject'=>'Week5 synthetic','description'=>'Synthetic review fixture'], null);
}
$legacy = complaint(); $before = ComplaintModel::find($legacy);
check(!ComplaintModel::classificationSupported(), 'Legacy schema reports pending migration');
reject(fn() => ComplaintActionModel::classify($legacy, $ids['admin'], 0, 'high', 'P1'), 409);
$migration=file_get_contents(__DIR__ . '/../../schema/extensions/week5_complaint_classification.pending.sql');
[$complaintDdl,$auditDdl]=explode('ALTER TABLE complaint_actions',$migration,2);
$db->exec($complaintDdl);
check(!ComplaintModel::classificationSupported(),'Partially applied migration is not enabled');
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'resolved',$ids['admin']),409);
$db->exec('ALTER TABLE complaint_actions'.$auditDdl);
check(!ComplaintModel::workflowSupported(), 'Workflow pending');
$workflow = file_get_contents(__DIR__ . '/../../schema/extensions/week5_complaint_workflow.pending.sql');
[$workflowComplaint, $workflowAudit] = explode('ALTER TABLE complaint_actions', $workflow, 2);
$db->exec($workflowComplaint);
check(!ComplaintModel::workflowSupported(), 'Partial workflow fails closed');
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'under_review',$ids['admin'],0),409);
$db->exec('ALTER TABLE complaint_actions'.$workflowAudit);
check(ComplaintModel::workflowSupported(), 'Complete workflow enabled');
$after = ComplaintModel::find($legacy);
foreach ($before as $key=>$value) check($after[$key] === $value, 'Historical field preserved ' . $key);
check($after['severity'] === null && $after['priority'] === null && (int)$after['complaint_version'] === 0, 'Historical complaint remains unclassified');
$row = ComplaintActionModel::classify($legacy, $ids['admin'], 0, 'critical', 'P1');
check($row['severity']==='critical' && $row['priority']==='P1' && (int)$row['complaint_version']===1, 'Classification persisted');
$audit = $db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll();
check(count($audit)===2 && $audit[0]['action_type']==='severity_changed' && $audit[1]['action_type']==='priority_changed', 'Separate severity and priority audit events');
check((int)$audit[0]['actor_user_id']===$ids['admin'] && $audit[0]['previous_severity']===null && $audit[0]['new_severity']==='critical' && $audit[1]['new_priority']==='P1', 'Audit actor and snapshots');
$same=ComplaintActionModel::classify($legacy,$ids['admin'],1,'critical','P1');
check((int)$same['complaint_version']===1 && (int)$db->query('SELECT COUNT(*) FROM complaint_actions')->fetchColumn()===2,'No-op preserves version/history');
reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],0,'low','P4'),409);
foreach (['High','urgent','', 'P1'] as $value) reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],1,$value,'P1'));
foreach (['p1','normal','', 'P5'] as $value) reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],1,'high',$value));
reject(fn()=>$db->exec("UPDATE complaints SET severity='fatal' WHERE complaint_id=$legacy"));
reject(fn()=>$db->exec("UPDATE complaints SET priority='P5' WHERE complaint_id=$legacy"));
reject(fn()=>$db->exec("UPDATE complaints SET complaint_version=-1 WHERE complaint_id=$legacy"));
foreach (['customer','area_manager','manager_foreign'] as $role) reject(fn()=>ComplaintActionModel::classify($legacy,$ids[$role],1,'low','P4'),403);
$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$ids['admin']]);
reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],1,'low','P4'),403);
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'resolved',$ids['admin'],1),403);
$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['admin']]);
$db->prepare("UPDATE users SET role='customer' WHERE user_id=?")->execute([$ids['admin']]);
reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],1,'low','P4'),403);
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'resolved',$ids['admin'],1),403);
$db->prepare("UPDATE users SET role='admin' WHERE user_id=?")->execute([$ids['admin']]);
$db->prepare("UPDATE users SET account_status='banned' WHERE user_id=?")->execute([$ids['customer']]);
reject(fn()=>complaint());
$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['customer']]);
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'resolved',$ids['admin']),422);
ComplaintActionModel::changeStatus($legacy,'under_review',$ids['admin'],1);
reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],1,'low','P4'),409);
$row=ComplaintActionModel::classify($legacy,$ids['admin'],2,null,null);
check($row['severity']===null && $row['priority']===null && (int)$row['complaint_version']===3,'Explicit unclassification');
$last=$db->query('SELECT * FROM complaint_actions ORDER BY action_id DESC LIMIT 1')->fetch();
check($last['previous_severity']==='critical' && $last['new_severity']===null && $last['previous_priority']==='P1' && $last['new_priority']===null,'Null audit snapshots retained');
$fingerprint=serialize([ComplaintModel::find($legacy),$db->query('SELECT * FROM complaint_actions')->fetchAll()]);
$db->exec("CREATE TRIGGER week5_reject_audit BEFORE INSERT ON complaint_actions FOR EACH ROW BEGIN IF NEW.action_type <> 'severity_changed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'; END IF; END");
reject(fn()=>ComplaintActionModel::classify($legacy,$ids['admin'],3,'high','P2'));
check(serialize([ComplaintModel::find($legacy),$db->query('SELECT * FROM complaint_actions')->fetchAll()])===$fingerprint,'Audit failure rolls back classification/version');
$db->beginTransaction();
reject(fn()=>ComplaintActionModel::changeStatus($legacy,'resolved',$ids['admin'],3));
check($db->inTransaction() && (int)ComplaintModel::find($legacy)['complaint_version']===3,'Failed nested status preserves caller transaction');
$db->rollBack(); $db->exec('DROP TRIGGER week5_reject_audit');
$db->beginTransaction(); ComplaintActionModel::classify($legacy,$ids['admin'],3,'medium','P3'); $db->rollBack();
check((int)ComplaintModel::find($legacy)['complaint_version']===3,'Caller rollback respected');
$classified=[];
foreach (ComplaintModel::PRIORITIES as $i=>$priority) {
    $id=complaint(); $classified[]=$id;
    ComplaintActionModel::classify($id,$ids['admin'],0,ComplaintModel::SEVERITIES[$i],$priority);
}
$tie=complaint(); ComplaintActionModel::classify($tie,$ids['admin'],0,'low','P1');
function listing(string $severity='',string $priority='',string $direction='asc',int $page=1,int $size=50): array {
    return ComplaintModel::listing(null,'Week5','', 'Other','priority',$direction,$page,$size,$severity,$priority);
}
foreach (ComplaintModel::PRIORITIES as $priority) foreach(listing('',$priority)['items'] as $item) check($item['priority']===$priority,'Priority filtering');
foreach (ComplaintModel::SEVERITIES as $severity) foreach(listing($severity)['items'] as $item) check($item['severity']===$severity,'Severity filtering');
check(listing('unclassified','unclassified')['total']===1,'Unclassified filters');
$ascending=listing()['items']; $descending=listing('','','desc')['items'];
check(array_column($ascending,'priority')===['P1','P1','P2','P3','P4',null],'P1 first, null last');
check(array_column($descending,'priority')===['P4','P3','P2','P1','P1',null],'Descending priority, null last');
check((int)$ascending[0]['complaint_id'] < (int)$ascending[1]['complaint_id'],'Deterministic ID tie break');
$paged=[]; for($page=1;$page<=3;$page++) $paged=array_merge($paged,array_column(listing('','','asc',$page,2)['items'],'complaint_id'));
check($paged===array_column($ascending,'complaint_id'),'Pagination preserves complete order');
check(ComplaintModel::listing($ids['delivery_personnel'],'','','','priority','asc',1,10)['total']===0,'Owner filtering retained');
reject(fn()=>listing('nonsense'));
check(!ComplaintModel::canView($row,$ids['area_manager'],'area_manager'),'Area Manager fails closed in model');
check(ComplaintModel::canView($row,$ids['customer'],'customer'),'Owner access retained');
// Another Admin gives concurrency workers distinct actor locks.
$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute(['admin_peer@week4.test',password_hash('Week4-Test-Only!42',PASSWORD_DEFAULT),'admin','Synthetic peer Admin','0779900099']);
$ids['admin_peer']=(int)$db->lastInsertId(); $db->exec('INSERT INTO admins(user_id) VALUES('.$ids['admin_peer'].')');
$fixture['ids']=$ids; $fixture['complaint']=$legacy; $fixture['races']=[complaint(),complaint(),complaint()]; $fixture['classified']=$classified;
file_put_contents(__DIR__.'/../../tmp/week5-fixture.json',json_encode($fixture,JSON_PRETTY_PRINT));
echo "PASS: $checks Week 5 backend checks; TEST_DATABASE={$fixture['database']}\n";
