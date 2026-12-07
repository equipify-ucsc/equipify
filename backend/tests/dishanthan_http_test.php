<?php
/** Uses only the retained native synthetic review environment. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/master_review_http_test.php';
$db=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$f['database'],'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
check(realpath($db->query('SELECT @@datadir')->fetchColumn())===realpath($f['datadir']),'Exact retained isolated server');
function demoLogin(string $role):string{global $f;$r=req('/backend/api/auth/login',200,'',['email'=>$role.'@equipify.test','password'=>'Equipify-Test-Only!2026','portal'=>$role]);$cookie='';foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (EQUIPIFY_REVIEW_SESSION=[^;]+)/i',$h,$m))$cookie=$m[1];check($cookie!=='','Review cookie');return $cookie;}
req('/backend/api/admin/dashboard',401);
foreach($f['accounts'] as $a){$role=$a['role'];$cookie=demoLogin($role);$r=req('/backend/api/admin/dashboard',$role==='admin'?200:403,$cookie);
 if($role==='admin'){
  $d=$r['data'];check($d['total_users']===(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn(),'Total users includes all seven roles');
  check($d['open_complaints']===(int)$db->query("SELECT COUNT(*) FROM complaints WHERE status='open'")->fetchColumn(),'Open count current');
  check($d['documents']['pending']===(int)$db->query("SELECT COUNT(*) FROM credential_docs WHERE verification_status='pending'")->fetchColumn(),'Pending count current');
  check($d['active_rentals']===null&&$d['rental_activity']===null,'Unsupported metrics explicitly null');
  $page=req('/backend/api/complaints?per_page=2&page=2&sort=subject&direction=asc',200,$cookie)['data'];check(count($page['items'])===2&&$page['total']>=25,'Complaint paging');
  foreach(['open','under_review','resolved','dismissed','escalated'] as $status){$p=req('/backend/api/complaints?status='.$status,200,$cookie)['data'];check($p['total']>0,'Demo status populated '.$status);foreach($p['items'] as $item)check($item['status']===$status,'Status filter');}
  $p=req('/backend/api/complaints?severity=critical&priority=P1',200,$cookie)['data'];check($p['total']>0,'Severity/priority populated');
  $pending=(int)$db->query("SELECT COUNT(*) FROM credential_docs WHERE verification_status='pending'")->fetchColumn();
  $p=req('/backend/api/admin/documents?status=pending&per_page=2',200,$cookie)['data'];
  check($p['total']===$pending&&count($p['items'])===min(2,$pending),'Pending doc pagination matches persisted state');
  // Earlier browser runs may have reviewed every pending document. Still verify
  // paging and authorized streaming against the preserved synthetic documents.
  $allDocs=req('/backend/api/admin/documents?per_page=2',200,$cookie)['data'];
  check(count($allDocs['items'])===2,'Document pagination');
  $doc=$allDocs['items'][0]['credential_doc_id'];req('/backend/api/admin/documents/'.$doc.'/file',200,$cookie);
 }else {req('/backend/api/admin/documents',403,$cookie);req('/backend/api/admin/users',403,$cookie);}
 $notice=req('/backend/api/notifications?per_page=50',200,$cookie)['data'];$count=req('/backend/api/notifications/unread-count',200,$cookie)['data']['count'];
 $s=$db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');$s->execute([$f['ids'][$role]]);check($count===(int)$s->fetchColumn(),'Persisted unread total '.$role);
 foreach($notice['items'] as $n)check(!str_contains($n['body']??'','Synthetic evidence only'),'Notification does not leak complaint evidence');
 if($role==='area_manager'){
  req('/backend/api/complaints',403,$cookie);$staff=req('/backend/api/area-manager/delivery-personnel',200,$cookie)['data'];check(count($staff)===7,'Area manager sees own seven drivers, not foreign three');
  $foreign=$db->query("SELECT user_id FROM users WHERE email='demo.delivery_personnel.7@equipify.test'")->fetchColumn();req('/backend/api/area-manager/delivery-personnel/'.$foreign,404,$cookie);
  req('/backend/api/area-manager/conversations',404,$cookie);
 }
 req('/backend/api/auth/logout',200,$cookie,[]);req('/backend/api/admin/dashboard',401,$cookie);
}
foreach([6,7] as $n)req('/backend/api/auth/login',403,'',['email'=>"demo.customer.$n@equipify.test",'password'=>'Equipify-Test-Only!2026','portal'=>'customer']);
check((int)$db->query('SELECT COUNT(*) FROM (SELECT event_key FROM notifications WHERE event_key IS NOT NULL GROUP BY event_key,user_id HAVING COUNT(*)>1) d')->fetchColumn()===0,'No duplicate notification events per recipient');
check((int)$db->query('SELECT COUNT(*) FROM messages m LEFT JOIN conversation_participants p ON p.conversation_id=m.conversation_id AND p.user_id=m.sender_id WHERE p.user_id IS NULL')->fetchColumn()===0,'Every message sender participates');
check((int)$db->query('SELECT COUNT(DISTINCT complainant_role) FROM complaints')->fetchColumn()===5,'All five complainant roles');
echo "PASS: $checks combined native HTTP/demo/security checks. Human manual testing NOT RUN.\n";
