<?php
/** Immutable-source, numbered-selection and real isolated legacy-to-full checks. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
require __DIR__.'/../models/NotificationModel.php';
// Stable across Git LF/CRLF checkouts; raw relocation hashes are separately verified in tmp.
function sourceHash(string $file):string{return hash('sha256',str_replace("\r\n","\n",file_get_contents($file)));}
$checks=0;function check(bool $ok,string $why):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$why);$checks++;}
$root=realpath(__DIR__.'/../../schema');
$hashes=[
 'week4_delivery_personnel_assignment.sql'=>'d93d03ce3bce6873d04ab7a7f6a9095d5c878a39a2739437f0ddaa8ed1bcf538',
 'week5_account_sanctions.pending.sql'=>'0865b218c241f22f9aa95b719171a3fe93d281774b9667eb0904d67091357729',
 'week5_complaint_classification.pending.sql'=>'4c99722d8eba80ea2810650222c25e5ae8ad6039523a6c918e18b46fcb8ba6a0',
 'week5_complaint_workflow.pending.sql'=>'879b77ef4035d601348d4684da233f502830fc2254bae5ea4b02f323981cef7f',
 'week5_notification_events.pending.sql'=>'3e6c65c8b9b357909e9d0345f2324f5e812c74f93bd8dfdd3ace167007272e2b',
 'week5_sanction_status_compatibility.pending.sql'=>'c990987e9cdda7572c9bf7ebc098e3630dc50676b9f31a8e4366796ff899e5a0',
 'week7_notification_preferences.sql'=>'ae4ac29dd7043692d630afa0e31b5398444558f5bc3db72e28b32ca523df2c11',
];
check(!is_dir($root.'/extensions'),'Old folder removed');
$numbered=glob($root.'/[0-9][0-9][0-9]_*.sql');sort($numbered);$identities=[];
foreach($numbered as $file)$identities[]=basename($file).':'.sourceHash($file);
check(count($numbered)===38 && hash('sha256',implode("\n",$identities))==='355aa2fad44fcef6f1057d2ee9d655725a5f792a5258d193e7861a52c0f3a247','All original numbered files/bytes/order unchanged');
foreach($hashes as $file=>$hash){check(is_file($root.'/'.$file)&&sourceHash($root.'/'.$file)===$hash,'Exact relocated SQL '.$file);check(!in_array($root.'/'.$file,$numbered,true),'Excluded from numbered selection '.$file);}
// The unchanged normal fixture loader must not discover root week*.sql files.
$f=week4Fixture(false);$db=getDbConnection();
function columnExists(string $table,string $column):bool{global $db;$s=$db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$s->execute([$table,$column]);return (bool)$s->fetchColumn();}
check(!columnExists('deliveries','scheduled_end_at'),'Numbered-only install excludes assignment addition');
check(!columnExists('complaints','severity')&&!columnExists('complaints','resolution_outcome'),'Numbered-only install excludes classification/workflow');
check(!columnExists('account_sanctions','sanction_id'),'Numbered-only install excludes sanctions');
check(!columnExists('notifications','event_key'),'Numbered-only install excludes event key');
check(!columnExists('notification_preferences','user_id'),'Numbered-only install excludes preferences');
$db->prepare("INSERT INTO complaints(complainant_id,complainant_role,against_user_id,against_role,category,subject,description) VALUES(?,'customer',?,'renting_party','Other','Synthetic preserved subject','Synthetic legacy body')")->execute([$f['ids']['customer'],$f['ids']['renting_party']]);$complaint=(int)$db->lastInsertId();
$db->prepare("INSERT INTO notifications(user_id,type,title,body,is_read) VALUES(?,'complaint','Synthetic legacy notice','Synthetic preserved notice',1)")->execute([$f['ids']['admin']]);$notice=(int)$db->lastInsertId();
$delivery=week4Delivery($f['ids']['area_manager']);
$users=$db->query('SELECT * FROM users ORDER BY user_id')->fetchAll();
// This actual missing prerequisite must fail, rather than silently creating facts.
try{$db->exec(file_get_contents($root.'/week5_sanction_status_compatibility.pending.sql'));throw new LogicException('Missing prerequisite accepted');}catch(PDOException $e){check((int)($e->errorInfo[1]??0)===1146,'Compatibility before sanctions fails on missing prerequisite');}
$ordered=['week4_delivery_personnel_assignment.sql','week5_complaint_classification.pending.sql','week5_complaint_workflow.pending.sql','week5_account_sanctions.pending.sql','week5_sanction_status_compatibility.pending.sql','week5_notification_events.pending.sql','week7_notification_preferences.sql'];
foreach($ordered as $file){$db->exec(file_get_contents($root.'/'.$file));check(true,'Explicit dependency-ordered load '.$file);}
check($db->query('SELECT * FROM users ORDER BY user_id')->fetchAll()===$users,'User records preserved across additions');
$s=$db->prepare('SELECT subject,severity,priority,complaint_version,resolution_outcome FROM complaints WHERE complaint_id=?');$s->execute([$complaint]);$c=$s->fetch();
check($c['subject']==='Synthetic preserved subject'&&$c['severity']===null&&$c['priority']===null&&(int)$c['complaint_version']===0&&$c['resolution_outcome']===null,'Legacy complaint preserved without invented classification/outcome');
$s=$db->prepare('SELECT body,is_read,event_key FROM notifications WHERE notification_id=?');$s->execute([$notice]);$n=$s->fetch();check($n['body']==='Synthetic preserved notice'&&(int)$n['is_read']===1&&$n['event_key']===null,'Legacy notice/read state retained, no event backfill');
$s=$db->prepare('SELECT scheduled_end_at,assignment_version FROM deliveries WHERE delivery_id=?');$s->execute([$delivery]);$d=$s->fetch();check($d['scheduled_end_at']===null&&(int)$d['assignment_version']===0,'Legacy delivery has no invented deadline');
check(NotificationModel::eventKeysSupported(),'Real event dedup index installed');
check(NotificationModel::messagePreference($f['ids']['admin'])['source']==='default','Preference default preserved without backfill');
$type=$db->query("SHOW COLUMNS FROM account_sanctions LIKE 'previous_status'")->fetch();check(str_contains($type['Type'],'deactivated'),'Sanction compatibility installed after source');
// Effective functional contracts: inspect every field added/modified by the seven files.
$columns=[
 'deliveries'=>['scheduled_end_at','assignment_version'],
 'complaints'=>['severity','priority','complaint_version','status','resolution_outcome','resolved_by','resolved_at','dismissal_reason','dismissed_by','dismissed_at','escalation_reason','escalated_by','escalated_at'],
 'complaint_actions'=>['previous_severity','new_severity','previous_priority','new_priority','previous_status','new_status','workflow_reason','sanction_id','previous_account_status','new_account_status'],
 'account_sanctions'=>['sanction_id','target_user_id','complaint_id','actor_user_id','action_type','previous_status','new_status','reason','created_at'],
 'notifications'=>['event_key'],
 'notification_preferences'=>['user_id','category','channel','enabled','version','updated_at'],
];
foreach($columns as $table=>$names)foreach($names as $name)check(columnExists($table,$name),'Preserved effective column '.$table.'.'.$name);
$indexes=[
 'deliveries'=>['idx_deliveries_personnel_window'=>[1,['delivery_personnel_id','status','scheduled_at','scheduled_end_at']]],
 'complaints'=>['idx_complaints_priority_created'=>[1,['priority','created_at','complaint_id']],'idx_complaints_severity_created'=>[1,['severity','created_at','complaint_id']]],
 'complaint_actions'=>['uq_complaint_action_sanction'=>[0,['sanction_id']]],
 'account_sanctions'=>['PRIMARY'=>[0,['sanction_id']],'idx_sanctions_target_created'=>[1,['target_user_id','created_at','sanction_id']],'idx_sanctions_complaint_created'=>[1,['complaint_id','created_at','sanction_id']]],
 'notifications'=>['uq_notifications_user_event'=>[0,['user_id','event_key']]],
 'notification_preferences'=>['PRIMARY'=>[0,['user_id','category','channel']]],
];
foreach($indexes as $table=>$definitions)foreach($definitions as $name=>[$nonUnique,$fields]){
 $s=$db->prepare('SELECT COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX');$s->execute([$table,$name]);$rows=$s->fetchAll();
 check(array_column($rows,'COLUMN_NAME')===$fields && array_unique(array_map('intval',array_column($rows,'NON_UNIQUE')))===[$nonUnique] && array_filter(array_column($rows,'SUB_PART'))===[],'Preserved full index '.$table.'.'.$name);
}
$foreignKeys=[
 'fk_sanctions_target'=>['account_sanctions','users','target_user_id','RESTRICT','RESTRICT'],
 'fk_sanctions_actor'=>['account_sanctions','users','actor_user_id','RESTRICT','RESTRICT'],
 'fk_sanctions_complaint'=>['account_sanctions','complaints','complaint_id','RESTRICT','RESTRICT'],
 'fk_complaint_action_sanction'=>['complaint_actions','account_sanctions','sanction_id','RESTRICT','RESTRICT'],
 'fk_notification_preferences_user'=>['notification_preferences','users','user_id','CASCADE','CASCADE'],
];
foreach($foreignKeys as $name=>[$table,$parent,$field,$delete,$update]){
 $s=$db->prepare('SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=? ORDER BY ORDINAL_POSITION');$s->execute([$table,$name]);$actualFields=$s->fetchAll(PDO::FETCH_COLUMN);
 $s=$db->prepare('SELECT TABLE_NAME,REFERENCED_TABLE_NAME,DELETE_RULE,UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?');$s->execute([$table,$name]);$row=$s->fetch(PDO::FETCH_NUM);
 check($actualFields===[$field] && $row===[$table,$parent,$delete,$update],'Preserved FK actions '.$name);
}
foreach(['chk_deliveries_assignment_window','chk_notification_preferences_category','chk_notification_preferences_channel','chk_notification_preferences_enabled'] as $name){$s=$db->prepare('SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME=?');$s->execute([$name]);check((int)$s->fetchColumn()===1,'Preserved CHECK '.$name);}
foreach(['account_sanctions_no_update'=>'UPDATE','account_sanctions_no_delete'=>'DELETE'] as $name=>$event){$s=$db->prepare('SELECT EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');$s->execute([$name]);$row=$s->fetch();check($row && $row['EVENT_MANIPULATION']===$event && str_contains($row['ACTION_STATEMENT'],'45000'),'Preserved append-only trigger '.$name);}
$s=$db->query("SELECT CHARACTER_SET_NAME,COLLATION_NAME,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications' AND COLUMN_NAME='event_key'")->fetch(PDO::FETCH_NUM);check($s===['ascii','ascii_bin','YES'],'Event keys retain case-sensitive ASCII and nullable legacy behavior');
// Replaying CREATE/ADD scripts is not a valid substitute for a migration ledger.
foreach(array_diff($ordered,['week5_sanction_status_compatibility.pending.sql']) as $file){try{$db->exec(file_get_contents($root.'/'.$file));throw new LogicException('Duplicate migration accepted');}catch(PDOException $e){check(in_array((int)($e->errorInfo[1]??0),[1050,1060,1061],true),'Duplicate execution rejected '.$file);}}
if(in_array('--http',$argv,true))foreach(['week6'=>18106,'week7'=>18107] as $fixture=>$port){
    $meta=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/'.$fixture.'-fixture.json')),true,512,JSON_THROW_ON_ERROR);
    if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$meta['database']??''))throw new RuntimeException('Owned HTTP fixture required');
    foreach(array_keys($hashes) as $file){
        $headers=[];$curl=curl_init('http://127.0.0.1:'.$port.'/schema/'.$file);
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
        $raw=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
        check(in_array('X-Equipify-Test-Database: '.$meta['database'],$headers,true),'Owned HTTP fixture '.$fixture);
        check($status===403 && !preg_match('/CREATE TABLE|ALTER TABLE/',$raw===false?'':$raw),'Anonymous SQL denied '.$fixture.' '.$file);
    }
}
$inventory=['database'=>$f['database'],'source_files'=>$ordered];
foreach([
 'columns'=>"SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",
 'indexes'=>"SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
 'foreign_keys'=>"SELECT TABLE_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME,UPDATE_RULE,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME",
 'checks'=>"SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY CONSTRAINT_NAME",
 'triggers'=>"SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME",
] as $key=>$sql)$inventory[$key]=$db->query($sql)->fetchAll();
file_put_contents(__DIR__.'/../../tmp/schema-consolidation-inventory.json',json_encode($inventory,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "PASS: $checks SQL identity/exclusion/fresh/upgrade/column/index/FK/CHECK/trigger/replay/protection checks; isolated database ".$f['database']."\n";
