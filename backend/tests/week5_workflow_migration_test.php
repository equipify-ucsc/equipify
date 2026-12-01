<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';
$f=week4Fixture();$db=getDbConnection();
require __DIR__.'/../models/ComplaintActionModel.php';
$id=ComplaintModel::insert($f['ids']['customer'],'customer',$f['ids']['renting_party'],['category'=>'Other','subject'=>'Historical synthetic','description'=>'Preserve existing evidence reference'],null);
$db->prepare("INSERT INTO complaint_actions(complaint_id,actor_user_id,action_type,description,previous_status,new_status) VALUES(?,?,'status_changed','Historical private investigation','open','under_review')")->execute([$id,$f['ids']['admin']]);
$db->prepare("UPDATE complaints SET status='under_review' WHERE complaint_id=?")->execute([$id]);
$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week5_complaint_classification.pending.sql'));
ComplaintActionModel::classify($id,$f['ids']['admin'],0,'high','P1');
$complaint=$db->query('SELECT * FROM complaints')->fetchAll();$actions=$db->query('SELECT * FROM complaint_actions ORDER BY action_id')->fetchAll();
$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week5_complaint_workflow.pending.sql'));
foreach(['complaints'=>$complaint,'complaint_actions'=>$actions] as $table=>$before){$after=$db->query('SELECT * FROM '.$table.($table==='complaint_actions'?' ORDER BY action_id':''))->fetchAll();if(count($before)!==count($after))throw new RuntimeException('Lost rows');foreach($before as $i=>$row)foreach($row as $key=>$value)if($after[$i][$key]!==$value)throw new RuntimeException('Historical value changed');}
if(!ComplaintModel::workflowSupported())throw new RuntimeException('Workflow missing');
ComplaintActionModel::changeStatus($id,'escalated',$f['ids']['admin'],1,'Synthetic investigation');
echo "PASS: Prompt 3 synthetic upgrade preserves all complaint and audit fields; upgraded mutation succeeds\n";
