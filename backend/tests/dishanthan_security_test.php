<?php
/** Read-only identity verification, rolled-back synthetic security operations, file-only email. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=realpath(__DIR__.'/../..');$m=json_decode(file_get_contents($root.'/tmp/master-review-environment.json'),true);
if(($m['port']??0)!==13307||!preg_match('/\Aequipify_review_test_[a-z0-9_]+\z/',$m['database']))throw new RuntimeException('Unsafe metadata');
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$m['database']);putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');putenv('EQUIPIFY_SENDMAIL_EXE=');
require __DIR__.'/../core/ListQuery.php';require __DIR__.'/../models/LoginAttemptModel.php';require __DIR__.'/../models/MessageModel.php';require __DIR__.'/../core/PasswordResetUrl.php';require __DIR__.'/../services/Mailer.php';
$db=getDbConnection();if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($m['datadir']))throw new RuntimeException('Wrong isolated server');
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function deny(callable $fn):void{try{$fn();}catch(DomainException|InvalidArgumentException|RuntimeException $e){check(true,'Rejected');return;}throw new LogicException('Expected rejection');}
$before=[];foreach(['messages','notifications','conversations','conversation_participants','login_attempts'] as $t)$before[$t]=hash('sha256',serialize($db->query('SELECT * FROM '.$t)->fetchAll()));
$db->beginTransaction();try{
 $key='synthetic-audit-'.bin2hex(random_bytes(8)).'@equipify.test';$ip='192.0.2.125';check(!LoginAttemptModel::blocked($key,$ip),'New synthetic identifier not blocked');
 for($i=0;$i<4;$i++)LoginAttemptModel::record($key,null,false,$ip,'invalid_credentials');check(!LoginAttemptModel::blocked($key,$ip),'Four failures allowed');
 LoginAttemptModel::record($key,null,false,$ip,'invalid_credentials');check(LoginAttemptModel::blocked($key,$ip),'Five failures rate limited');
 for($i=0;$i<25;$i++)LoginAttemptModel::record('synthetic-'.$i.'@equipify.test',null,false,$ip,'invalid_credentials');check(LoginAttemptModel::blocked('other@equipify.test',$ip),'Thirty IP failures rate limited');
 $from=(int)$m['ids']['customer'];$to=(int)$m['ids']['renting_party'];$c=MessageModel::startConversation($from,'customer',$to);$cid=(int)$c['conversation_id'];$body='<script>window.DEMO_XSS=1</script> literal synthetic audit';$key=hash('sha256','rolled-back-'.random_bytes(16));
 $message=MessageModel::insert($from,$cid,$body,'customer',$key);$same=MessageModel::insert($from,$cid,$body,'customer',$key);check($message['message_id']===$same['message_id'],'Replay reuses message');
 deny(fn()=>MessageModel::insert($from,$cid,'different','customer',$key));
 $s=$db->prepare('SELECT COUNT(*) FROM notifications WHERE event_key=?');$s->execute(['message:'.$message['message_id'].':sent']);check((int)$s->fetchColumn()===1,'Message event deduplicated');
 $s=$db->prepare('SELECT body FROM notifications WHERE event_key=?');$s->execute(['message:'.$message['message_id'].':sent']);check(!str_contains((string)$s->fetchColumn(),'DEMO_XSS'),'Message content excluded from notice');
 deny(fn()=>MessageModel::messages((int)$m['ids']['maintenance_tech'],$cid,1,12,null,'maintenance_tech'));
 deny(fn()=>MessageModel::startConversation((int)$m['ids']['admin'],'admin',$to));
 deny(fn()=>MessageModel::startConversation((int)$m['ids']['area_manager'],'area_manager',$to));
 check(MessageModel::unreadTotal($to)>0,'Unread state persisted');MessageModel::messages($to,$cid,1,12,null,'renting_party');
 $s=$db->prepare('SELECT last_read_message_id FROM conversation_participants WHERE conversation_id=? AND user_id=?');$s->execute([$cid,$to]);check((int)$s->fetchColumn()>=$message['message_id'],'Read marker persisted in transaction');
}finally{if($db->inTransaction())$db->rollBack();}
foreach($before as $t=>$hash)check($hash===hash('sha256',serialize($db->query('SELECT * FROM '.$t)->fetchAll())),'Rollback preserves '.$t);
$token=str_repeat('a',64);$_SERVER['HTTP_HOST']='attacker.example';$_SERVER['HTTP_X_FORWARDED_HOST']='attacker.example';
putenv('EQUIPIFY_PASSWORD_RESET_URL=http://localhost:18099/frontend/Account/Reset%20Password/index.html');check(str_starts_with(PasswordResetUrl::build($token),'http://localhost:18099/'),'Trusted reset URL ignores Host');
foreach(['http://evil.example/reset','https://user:pass@example.test/reset','https://example.test/reset?q=1','https://example.test/reset#fragment',"https://example.test/\r\nInjected"] as $url){putenv('EQUIPIFY_PASSWORD_RESET_URL='.$url);deny(fn()=>PasswordResetUrl::build($token));}
deny(fn()=>PasswordResetUrl::build('bad'));
$dir=$root.'/tmp/dishanthan-mail-'.bin2hex(random_bytes(4));putenv('EQUIPIFY_MAIL_DIRECTORY='.$dir);putenv('EQUIPIFY_MAIL_FROM=demo-sender@equipify.test');putenv('EQUIPIFY_MAIL_TRANSPORT=file');
check(Mailer::send('demo-recipient@equipify.test','Synthetic audit','<p>Synthetic audit only.</p>'),'File-only email transport accepted');check(count(glob($dir.'/*.eml'))===1,'One local email artifact');
check(!Mailer::send("demo@equipify.test\r\nBcc: other@equipify.test",'Synthetic','body'),'Header injection rejected');
putenv('EQUIPIFY_MAIL_TRANSPORT=sendmail');putenv('EQUIPIFY_MAIL_FALLBACK=none');check(!Mailer::send('demo@equipify.test','Synthetic','body'),'Live email opt-in disabled');
echo "PASS: $checks isolation/rate-limit/messaging/read-state/rollback/reset-URL/file-mail checks. No real email sent.\n";
