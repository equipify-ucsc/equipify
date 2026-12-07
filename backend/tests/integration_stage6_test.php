<?php
/** Synthetic-only Stage 6 model + real-bootstrap HTTP regression. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic database required');
putenv('EQUIPIFY_DB_NAME='.$f['database']);require __DIR__.'/../core/ListQuery.php';require __DIR__.'/../models/MessageModel.php';
$db=getDbConnection();if(!str_contains(str_replace('\\','/',$db->query('SELECT @@datadir')->fetchColumn()),'/tmp/'))throw new RuntimeException('Temporary server required');
$ids=$f['ids'];$checks=0;$base='http://127.0.0.1:18087';
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function reject(callable $operation,int $code=0):void{try{$operation();}catch(Throwable $e){check(!$code || $e->getCode()===$code,'Expected rejection '.$code);return;}throw new RuntimeException('Expected rejection');}
function req(string $verb,string $path,int $expected,?array $body=null,string $cookie=''):array{
 global $base,$f;$headers=[];$c=curl_init($base.'/backend/api'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$verb,CURLOPT_COOKIE=>$cookie,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Real bootstrap isolation marker');check($status===$expected || ($expected===201 && str_ends_with($path,'/conversations') && $status===200),"$verb $path expected $expected (or reused conversation) got $status $raw");
 return ['data'=>json_decode($raw,true)['data']??null,'headers'=>$headers,'raw'=>$raw];
}
function login(string $role):string{
 $r=req('POST','/auth/login',200,['email'=>$role.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);
 foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('Missing cookie');
}
$prefixes=['customer'=>'/customer','renting_party'=>'/renting-party','freelance_worker'=>'/freelancer','delivery_personnel'=>'/delivery-personnel','maintenance_tech'=>'/technician'];
$roles=array_merge(array_keys($prefixes),['admin','area_manager']);$cookies=[];foreach($roles as $role)$cookies[$role]=login($role);
// Exact established five-role matrix: no Admin/manager or same-role permission.
foreach($roles as $actor)foreach($roles as $target){
 $allowed=in_array($target,MessageModel::COUNTERPARTS[$actor]??[],true);
 if(isset($prefixes[$actor]))req('POST',$prefixes[$actor].'/conversations',$allowed?201:422,['participant_user_id'=>$ids[$target]],$cookies[$actor]);
 else foreach($prefixes as $prefix)req('GET',$prefix.'/conversations',403,null,$cookies[$actor]);
}
$c=MessageModel::startConversation($ids['customer'],'customer',$ids['renting_party']);$cid=(int)$c['conversation_id'];
check(!$c['created'],'Reverse and repeated direct starts reuse history');
foreach($prefixes as $role=>$prefix){
 req('GET',$prefix.'/conversations',401);req('GET',$prefix.'/messages?conversation_id='.$cid,401);req('POST',$prefix.'/messages',401,['conversation_id'=>$cid,'body'=>'x']);
 foreach($roles as $other)if($other!==$role)req('GET',$prefix.'/conversations',403,null,$cookies[$other]);
 req('GET',$prefix.'/conversations?per_page=1&q=%27%20OR%201=1',200,null,$cookies[$role]);
}
foreach(['/conversations','/messages','/messaging/contacts','/admin/conversations','/area-manager/conversations'] as $path)req('GET',$path,404,null,$cookies['admin']);
// Malformed IDs, unexpected sender/recipient overrides, Unicode and length boundaries.
foreach([null,0,-1,true,1.5,[],"1 OR 1=1"] as $id)req('POST','/customer/messages',422,['conversation_id'=>$id,'body'=>'x'],$cookies['customer']);
foreach(['',"  ",str_repeat('x',2001),str_repeat('?',2001),"a\0b",['bad']] as $body)req('POST','/customer/messages',422,['conversation_id'=>$cid,'body'=>$body],$cookies['customer']);
req('POST','/customer/messages',422,['conversation_id'=>$cid,'body'=>'x','sender_id'=>$ids['admin']],$cookies['customer']);
req('POST','/customer/messages',422,['conversation_id'=>$cid,'body'=>'x','request_key'=>'bad'],$cookies['customer']);
$secret='<script>globalThis.MESSAGE_XSS=1</script> SECRET private message';$key=bin2hex(random_bytes(32));
$message=req('POST','/customer/messages',201,['conversation_id'=>$cid,'body'=>$secret,'request_key'=>$key],$cookies['customer'])['data'];
$mid=(int)$message['message_id'];check($message['sender']==='me' && $message['body']===$secret,'Persisted literal content');
$again=req('POST','/customer/messages',201,['conversation_id'=>$cid,'body'=>$secret,'request_key'=>$key],$cookies['customer'])['data'];check($again['message_id']===$message['message_id'],'Same logical send replay is idempotent');
req('POST','/customer/messages',409,['conversation_id'=>$cid,'body'=>'changed','request_key'=>$key],$cookies['customer']);
$q=$db->prepare('SELECT * FROM notifications WHERE event_key=?');$q->execute(['message:'.$mid.':sent']);$notice=$q->fetchAll();
check(count($notice)===1 && (int)$notice[0]['user_id']===$ids['renting_party'],'Only actual recipient gets deduplicated notification');check(!str_contains(json_encode($notice),'SECRET') && $notice[0]['type']==='message','Notification preview excludes private content');
check(str_contains($notice[0]['link'],'/Renting%20Party/Messages/index.html?conversation_id='.$cid),'Role-local exact-ID notification link');
foreach(['freelance_worker','delivery_personnel','maintenance_tech'] as $stranger){
 $prefix=$prefixes[$stranger];req('GET',$prefix.'/messages?conversation_id='.$cid,404,null,$cookies[$stranger]);req('POST',$prefix.'/messages',404,['conversation_id'=>$cid,'body'=>'intrusion'],$cookies[$stranger]);
 check(req('GET',$prefix.'/conversations?conversation_id='.$cid,200,null,$cookies[$stranger])['data']['items']===[],'Foreign ID exposes no metadata');
}
$before=MessageModel::unreadTotal($ids['renting_party']);check($before>0,'Unread persisted');
$list=req('GET','/renting-party/conversations?per_page=1',200,null,$cookies['renting_party'])['data'];check($list['unread_total']===$before,'Unread total independent of list pagination');
$thread=req('GET','/renting-party/messages?conversation_id='.$cid.'&per_page=1',200,null,$cookies['renting_party'])['data'];check($thread['items'][0]['message_id']===$message['message_id'],'Recipient sees own thread');
check(MessageModel::unreadTotal($ids['renting_party'])<$before,'Read state persisted across existing unread history');
$afterRead=MessageModel::unreadTotal($ids['renting_party']);
$stamp=$db->query('SELECT last_read_message_id FROM conversation_participants WHERE conversation_id='.$cid.' AND user_id='.$ids['renting_party'])->fetchColumn();
$boundary=$thread['snapshot_id'];MessageModel::insert($ids['customer'],$cid,'new arrival','customer');
$thread=req('GET','/renting-party/messages?conversation_id='.$cid.'&snapshot_id='.$boundary,200,null,$cookies['renting_party'])['data'];
check(!in_array('new arrival',array_column($thread['items'],'body'),true),'Snapshot pages exclude newer arrivals');check(MessageModel::unreadTotal($ids['renting_party'])===$afterRead+1,'New arrival not silently marked read');
check($stamp===$db->query('SELECT last_read_message_id FROM conversation_participants WHERE conversation_id='.$cid.' AND user_id='.$ids['renting_party'])->fetchColumn(),'Older snapshot does not regress or advance marker');
req('POST','/customer/messages',201,['conversation_id'=>$cid,'body'=>str_repeat('?',2000)],$cookies['customer']);
// Revocation and role changes invalidate old sessions; restored accounts cannot reuse them.
foreach($prefixes as $role=>$prefix)foreach(['suspended','banned','deactivated'] as $status){
 $cookie=login($role);$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$ids[$role]]);
 foreach([['GET','/conversations',null],['GET','/message-users?search=Synthetic',null],['GET','/messages?conversation_id='.$cid,null],['POST','/messages',['conversation_id'=>$cid,'body'=>'denied']],['POST','/conversations',['participant_user_id'=>$ids['customer']]]] as [$verb,$suffix,$body]){
  $cookie=loginBlockedSession($cookie,$role,$status,$prefix,$verb,$suffix,$body);
 }
 $db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids[$role]]);req('GET',$prefix.'/conversations',401,null,$cookie);
}
function loginBlockedSession(string $cookie,string $role,string $status,string $prefix,string $verb,string $suffix,?array $body):string{
 // First request returns 403 and clears identity; following requests return 401.
 static $seen=[];$key=$role.':'.$status;$expected=isset($seen[$key])?401:403;$seen[$key]=true;req($verb,$prefix.$suffix,$expected,$body,$cookie);return $cookie;
}
foreach($prefixes as $role=>$prefix){$cookie=login($role);$db->prepare("UPDATE users SET role='admin' WHERE user_id=?")->execute([$ids[$role]]);req('GET',$prefix.'/conversations',401,null,$cookie);$db->prepare('UPDATE users SET role=? WHERE user_id=?')->execute([$role,$ids[$role]]);}
// Inactive and forbidden recipients cannot receive new writes; existing participant history remains readable.
foreach(['suspended','banned','deactivated'] as $status){$db->prepare('UPDATE users SET account_status=? WHERE user_id=?')->execute([$status,$ids['renting_party']]);reject(fn()=>MessageModel::insert($ids['customer'],$cid,'denied','customer'),403);reject(fn()=>MessageModel::startConversation($ids['customer'],'customer',$ids['renting_party']));$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$ids['renting_party']]);}
$db->prepare("UPDATE users SET role='admin' WHERE user_id=?")->execute([$ids['renting_party']]);reject(fn()=>MessageModel::insert($ids['customer'],$cid,'denied','customer'),403);check(MessageModel::messages($ids['customer'],$cid,1,12,null,'customer')['items']!==[],'Existing participant history retained after counterpart role change');$db->prepare("UPDATE users SET role='renting_party' WHERE user_id=?")->execute([$ids['renting_party']]);
$counts=fn()=>[$db->query('SELECT COUNT(*) FROM messages')->fetchColumn(),$db->query("SELECT COUNT(*) FROM notifications WHERE type='message'")->fetchColumn()];$beforeCounts=$counts();
$db->beginTransaction();MessageModel::insert($ids['customer'],$cid,'outer rollback','customer');$db->rollBack();check($counts()===$beforeCounts,'Outer rollback includes message and notification');
$db->exec("CREATE TRIGGER stage6_notification_failure BEFORE INSERT ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'");
try{reject(fn()=>MessageModel::insert($ids['customer'],$cid,'notification failure','customer'));check($counts()===$beforeCounts,'Notification failure rolls back message');}finally{$db->exec('DROP TRIGGER stage6_notification_failure');}
$oldIndex=$db->query('SELECT notification_id,event_key FROM notifications ORDER BY notification_id')->fetchAll();$db->exec('ALTER TABLE notifications DROP INDEX uq_notifications_user_event');
try{reject(fn()=>MessageModel::insert($ids['customer'],$cid,'migration missing','customer'),409);check($counts()===$beforeCounts,'Missing event index fails closed and rolls back');}finally{$db->exec('ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_user_event(user_id,event_key)');}
check($oldIndex===$db->query('SELECT notification_id,event_key FROM notifications ORDER BY notification_id')->fetchAll(),'Existing Stage 5 event identities preserved');
// Reapplying a fresh-install migration must fail safely without replacing history.
$history=$db->query('SELECT * FROM messages ORDER BY message_id')->fetchAll();reject(fn()=>$db->exec(file_get_contents(__DIR__.'/../../schema/036_create_messaging.sql')));check($history===$db->query('SELECT * FROM messages ORDER BY message_id')->fetchAll(),'Reapply cannot overwrite history');
// Long, paginated browser fixture: each approved pair has real history.
foreach($prefixes as $role=>$prefix){$target=MessageModel::COUNTERPARTS[$role][0];$c=MessageModel::startConversation($ids[$role],$role,$ids[$target]);for($i=0;$i<16;$i++)MessageModel::insert($ids[$target],(int)$c['conversation_id'],'Stage6 synthetic '.$i.' <img src=x onerror=alert(1)>',$target);}
$f['stage6_conversation']=$cid;file_put_contents(__DIR__.'/../../tmp/integration-stage6-fixture.json',json_encode($f,JSON_PRETTY_PRINT));
echo "PASS: $checks Stage 6 real-bootstrap integration/security/history/notification checks\n";
