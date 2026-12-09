<?php
/** Synthetic native review upload isolation; never targets the original database. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/master_review_http_test.php';
require_once __DIR__.'/../core/Upload.php';
$owned=json_decode(preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents(__DIR__.'/../../tmp/master-review-processes.json')),true,512,JSON_THROW_ON_ERROR);
$storage=dirname($owned['datadir']).'/storage';
$original=realpath(__DIR__.'/../storage');
$before=[];
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($original,FilesystemIterator::SKIP_DOTS)) as $file) {
    if($file->isFile())$before[$file->getPathname()]=hash_file('sha256',$file->getPathname());
}
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_REVIEW_STORAGE='.$storage);
check(realpath(Upload::root())===realpath($storage),'Separate review upload root');
foreach([['3306',$f['database'],$storage],['13307','equipify',$storage],['13307',$f['database'],$original]] as [$port,$name,$dir]){
    putenv('EQUIPIFY_DB_PORT='.$port);putenv('EQUIPIFY_DB_NAME='.$name);putenv('EQUIPIFY_REVIEW_STORAGE='.$dir);
    try{Upload::root();throw new LogicException('Unsafe override accepted');}catch(RuntimeException $e){check(true,'Unsafe root configuration rejected');}
}
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_REVIEW_STORAGE='.$storage);
$cookie='';$account=array_values(array_filter($f['accounts'],fn($a)=>$a['role']==='customer'))[0];
$login=req('/backend/api/auth/login',200,'',['email'=>$account['email'],'password'=>$account['password'],'portal'=>'customer']);
foreach($login['headers'] as $h)if(preg_match('/^Set-Cookie: (EQUIPIFY_REVIEW_SESSION=[^;]+)/i',$h,$m))$cookie=$m[1];
check($cookie!=='','Isolated photo test login');
$png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
$photo=req('/backend/api/profile/photo',200,$cookie,['photo'=>['name'=>'untrusted.php','data'=>$png]]);
$pdo=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$f['database'],'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$q=$pdo->prepare('SELECT profile_photo_url FROM users WHERE user_id=?');$q->execute([$f['ids']['customer']]);$path=$q->fetchColumn();
check(is_string($path)&&Upload::isStoredPath($path),'Persisted safe photo path');
check(is_file($storage.'/'.$path)&&!is_file($original.'/'.$path),'Upload exists only in separate review store');
$image=req('/backend/api/profile/photo',200,$cookie);check($image['raw']===base64_decode($png),'Authorized photo stream uses review store');
$complaint=req('/backend/api/complaints',201,$cookie,[
    'against_user_id'=>$f['ids']['renting_party'],'category'=>'Other',
    'subject'=>'Synthetic evidence storage regression','description'=>'Isolated security test only',
    'attachment'=>['name'=>'untrusted.php','data'=>$png],
]);
$evidenceId=(int)$complaint['data']['complaint_id'];
$q=$pdo->prepare('SELECT attachment_url FROM complaints WHERE complaint_id=?');$q->execute([$evidenceId]);
$evidencePath=$q->fetchColumn();
check(is_string($evidencePath)&&Upload::isStoredPath($evidencePath),'Evidence uses a managed isolated path');
$evidenceUrl='/backend/api/complaints/'.$evidenceId.'/attachment';
check(req($evidenceUrl,200,$cookie)['raw']===base64_decode($png),'Authorized evidence bytes');
try {
    file_put_contents($storage.'/'.$evidencePath,'Synthetic invalid image bytes');
    req($evidenceUrl,404,$cookie);
} finally {
    file_put_contents($storage.'/'.$evidencePath,base64_decode($png));
}
check(req($evidenceUrl,200,$cookie)['raw']===base64_decode($png),'Valid evidence restored after rejection');
req('/tmp/'.basename(dirname($owned['datadir'])).'/storage/'.$path,403,$cookie);
$c=curl_init($base.'/backend/api/profile/photo');curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>'DELETE',CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>'{}']);curl_exec($c);check(curl_getinfo($c,CURLINFO_RESPONSE_CODE)===200,'Delete synthetic photo');curl_close($c);
clearstatcache(true, $storage.'/'.$path);
check(!is_file($storage.'/'.$path),'Delete removes isolated file');
req('/backend/api/profile/photo',404,$cookie);req('/backend/api/auth/logout',200,$cookie,[]);
$after=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($original,FilesystemIterator::SKIP_DOTS)) as $file)if($file->isFile())$after[$file->getPathname()]=hash_file('sha256',$file->getPathname());
check($after===$before,'Original workspace storage unchanged');
echo "PASS: $checks combined HTTP and separate review upload checks.\n";
