<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/db_config.php';require __DIR__.'/../tools/IsolatedMessagingUpgrade.php';
require __DIR__.'/../core/ListQuery.php';require __DIR__.'/../models/MessageModel.php';
if((int)getenv('EQUIPIFY_DB_PORT')!==13307)throw new RuntimeException('Isolated port required');
putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');putenv('EQUIPIFY_SENDMAIL_EXE=');
if(($argv[1]??'')==='--worker'){
    $f=json_decode(file_get_contents(__DIR__.'/../../tmp/master-legacy-upgrade-fixture.json'),true);
    if(!preg_match('/\Aequipify_messaging_upgrade_test_[a-z0-9_]+\z/',$f['database']))exit(2);
    putenv('EQUIPIFY_DB_NAME='.$f['database']);echo "READY\n";flush();fgets(STDIN);
    echo json_encode(MessageModel::insert(1,1,'Concurrent synthetic upgrade send','customer',$argv[2]))."\n";exit;
}
$server=new PDO('mysql:host=127.0.0.1;port=13307;charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!str_contains(str_replace('\\','/',(string)$server->query('SELECT @@datadir')->fetchColumn()),'/tmp/master-review-db-'))throw new RuntimeException('Review datadir required');
$checks=0;function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function reject(callable $f,string $label):void{try{$f();}catch(Throwable $e){check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
function cloneDb(PDO $server): array{
    $name='equipify_messaging_upgrade_test_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(4));$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$name.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec(file_get_contents(__DIR__.'/../../schema/001_create_users.sql'));
    $sql=file_get_contents(__DIR__.'/../../schema/036_create_messaging.sql');
    $sql=preg_replace('/^ request_key .*\R/m','',$sql);$sql=preg_replace('/^ UNIQUE INDEX uq_messages_request_key.*\R/m','',$sql);$db->exec($sql);
    $db->exec(file_get_contents(__DIR__.'/../../schema/033_create_notifications.sql'));$db->exec(file_get_contents(__DIR__.'/../../schema/extensions/week5_notification_events.pending.sql'));
    $hash=password_hash('Synthetic-Only!42',PASSWORD_DEFAULT);
    foreach(['customer','renting_party'] as $i=>$role)$db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone) VALUES(?,?,?,?,?)')->execute([$role.'@upgrade.test',$hash,$role,'Synthetic '.$role,'077900000'.$i]);
    $db->exec('INSERT INTO conversations(conversation_id) VALUES(1)');$db->exec('INSERT INTO conversation_participants(conversation_id,user_id) VALUES(1,1),(1,2)');
    $db->exec("INSERT INTO messages(conversation_id,sender_id,body) VALUES(1,1,'Synthetic historical <script>literal</script>'),(1,2,'Synthetic historical reply')");
    $db->exec('UPDATE conversation_participants SET last_read_message_id=2 WHERE user_id=1');return [$db,$name];
}
[$db,$name]=cloneDb($server);
$before=$db->query('SELECT * FROM messages ORDER BY message_id')->fetchAll();$participants=$db->query('SELECT * FROM conversation_participants ORDER BY user_id')->fetchAll();
reject(fn()=>IsolatedMessagingUpgrade::run($db,false),'Writers-running upgrade refused');
$result=IsolatedMessagingUpgrade::run($db,true);check($result['legacy_messages_preserved']===2,'Two legacy messages preserved');
check($before===$db->query('SELECT message_id,conversation_id,sender_id,body,sent_at FROM messages ORDER BY message_id')->fetchAll(),'All historical message fields unchanged');
check($participants===$db->query('SELECT * FROM conversation_participants ORDER BY user_id')->fetchAll(),'Membership/read state unchanged');
check($db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()==0,'No retrospective notifications');
$keys=$db->query('SELECT request_key FROM messages ORDER BY message_id')->fetchAll(PDO::FETCH_COLUMN);check(count(array_unique($keys))===2 && strlen($keys[0])===64,'Unique legacy keys');
check(IsolatedMessagingUpgrade::run($db,true)['changed']===false,'Completed rerun is metadata-only');
check($keys===$db->query('SELECT request_key FROM messages ORDER BY message_id')->fetchAll(PDO::FETCH_COLUMN),'Completed rerun preserves keys');
file_put_contents(__DIR__.'/../../tmp/master-legacy-upgrade-fixture.json',json_encode(['database'=>$name]));putenv('EQUIPIFY_DB_NAME='.$name);
$key=bin2hex(random_bytes(32));$jobs=[];
for($i=0;$i<2;$i++){$p=proc_open([PHP_BINARY,__FILE__,'--worker',$key],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p)||trim(fgets($pipes[1]))!=='READY')throw new RuntimeException('Worker startup failed');$jobs[]=[$p,$pipes];}
foreach($jobs as [$p,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];
foreach($jobs as [$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($err.$out);$results[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);}
check($results[0]['message_id']===$results[1]['message_id'],'Real concurrent retries persist once after upgrade');
check((int)$db->query('SELECT COUNT(*) FROM messages')->fetchColumn()===3 && (int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===1,'Exactly one message/notice for concurrent retry');
$main=getDbConnection();$main->beginTransaction();MessageModel::insert(1,1,'Synthetic rollback','customer');$main->rollBack();
check((int)$db->query('SELECT COUNT(*) FROM messages')->fetchColumn()===3 && (int)$db->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===1,'Message/notice outer rollback preserved after upgrade');
[$bad,$badName]=cloneDb($server);$bad->exec('UPDATE conversation_participants SET last_read_message_id=999 WHERE user_id=1');
reject(fn()=>IsolatedMessagingUpgrade::run($bad,true),'Invalid read markers fail before DDL');
check(count(IsolatedMessagingUpgrade::inventory($bad)['columns'])>0 && !array_filter(IsolatedMessagingUpgrade::inventory($bad)['columns'],static fn($r)=>$r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key'),'No key added on failed legacy data validation');
[$partial,$partialName]=cloneDb($server);
reject(fn()=>IsolatedMessagingUpgrade::run($partial,true,static function(){throw new RuntimeException('Synthetic interrupted backfill');}),'Interrupted DDL fixture retained for review');
reject(fn()=>IsolatedMessagingUpgrade::run($partial,true),'Partial backfill cannot be silently finalized on rerun');
echo "PASS: $checks isolated legacy messaging preservation/dedup/concurrency/rollback/partial-upgrade checks\n";
echo "LIMIT: canonical synthetic legacy shape only; original installed schema unavailable and not migrated.\n";
