<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php';week4Safety();require __DIR__.'/../core/Upload.php';
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/week9-fixture.json')),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Unsafe fixture');
putenv('EQUIPIFY_DB_NAME='.$f['database']);putenv('EQUIPIFY_REVIEW_STORAGE='.$f['storage']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))throw new RuntimeException('Wrong datadir');
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function req(string $method,string $path,int $expected,string $cookie='',?array $body=null):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:18109/backend/api'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));
 $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Owned fixture');check($status===$expected,"$path expected $expected got $status $raw");return ['data'=>json_decode($raw,true)['data']??null,'raw'=>$raw,'headers'=>$headers];
}
function login(string $role):string{$r=req('POST','/auth/login',200,'',['email'=>$role.'@week4.test','password'=>'Week4-Test-Only!42','portal'=>$role]);foreach($r['headers'] as $h)if(preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/i',$h,$m))return $m[1];throw new RuntimeException('Cookie missing');}
$worker=login('freelance_worker');$customer=login('customer');$owner=login('renting_party');$admin=login('admin');
$png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=';
$item=req('POST','/freelancer/portfolio',201,$worker,['title'=>'Synthetic <script>window.W9_XSS=1</script>','equipment'=>'Synthetic','image'=>['name'=>'evil.php.png','data'=>$png]])['data'];
$id=$item['portfolio_item_id']??$item['item_id'];$url='/freelancer/portfolio/'.$id.'/image';
$r=req('GET',$url,200,$worker);check($r['raw']===base64_decode($png),'Owner photo bytes');check(in_array('Cache-Control: no-store',$r['headers'],true),'Private image is not cached');req('GET',$url,403,$customer);req('GET',$url,401);
$s=$db->prepare('SELECT image_url FROM portfolio_items WHERE portfolio_item_id=?');$s->execute([$id]);$path=$s->fetchColumn();
check(Upload::isStoredPath($path) && is_file($f['storage'].'/'.$path),'Generated path and isolated storage');
file_put_contents($f['storage'].'/'.$path,'<?php echo "synthetic forbidden";');req('GET',$url,404,$worker);file_put_contents($f['storage'].'/'.$path,base64_decode($png));
$db->prepare('UPDATE portfolio_items SET image_url=? WHERE portfolio_item_id=?')->execute(['uploads/../config/db_config.php',$id]);req('GET',$url,404,$worker);$db->prepare('UPDATE portfolio_items SET image_url=? WHERE portfolio_item_id=?')->execute([$path,$id]);
req('POST','/profile/photo',422,$customer,['photo'=>['data'=>base64_encode('<?php echo "synthetic";')]]);
req('POST','/profile/photo',200,$customer,['photo'=>['name'=>'../../x.php','data'=>$png]]);check(req('GET','/profile/photo',200,$customer)['raw']===base64_decode($png),'Self profile photo persists');
$db->exec("CREATE TRIGGER week9_fail_portfolio BEFORE INSERT ON portfolio_items FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback'");
$before=glob($f['storage'].'/uploads/*');try{req('POST','/freelancer/portfolio',500,$worker,['title'=>'Synthetic failure','equipment'=>'Synthetic','image'=>['data'=>$png]]);}finally{$db->exec('DROP TRIGGER week9_fail_portfolio');}
check(glob($f['storage'].'/uploads/*')===$before,'Failed portfolio insert discards uploaded bytes');
// Hidden equipment owner exception must revalidate the current account.
$slug='week9-'.bin2hex(random_bytes(4));$db->prepare('INSERT INTO equipment_categories(slug,name) VALUES(?,?)')->execute([$slug,'Synthetic']);$category=(int)$db->lastInsertId();
$db->prepare('INSERT INTO equipment_types(category_id,slug,name) VALUES(?,?,?)')->execute([$category,$slug,'Synthetic']);$type=(int)$db->lastInsertId();
$db->prepare('INSERT INTO equipment(owner_id,type_id,title,condition_grade,district,address,daily_rate_lkr) VALUES(?,?,?,?,?,?,?)')->execute([$f['ids']['renting_party'],$type,'Synthetic <img src=x onerror=window.W9_XSS=1> listing','good','Colombo','Synthetic',1000]);$equipment=(int)$db->lastInsertId();
$prepared=Upload::prepare(['data'=>$png],Upload::IMAGES,3145728,'Photo');$photoPath=Upload::store($prepared);
require_once __DIR__.'/../models/EquipmentPhotoModel.php';$photoId=EquipmentPhotoModel::insert($equipment,$photoPath,true);
$db->prepare('UPDATE equipment_types SET is_active=0 WHERE type_id=?')->execute([$type]);$photoUrl='/equipment/'.$equipment.'/photos/'.$photoId;
req('GET',$photoUrl,200,$owner);req('GET',$photoUrl,404,$customer);req('GET',$photoUrl,404);
try{$db->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$f['ids']['renting_party']]);req('GET',$photoUrl,404,$owner);}finally{$db->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$f['ids']['renting_party']]);}
$db->prepare('UPDATE equipment_types SET is_active=1 WHERE type_id=?')->execute([$type]);req('GET',$photoUrl,200);file_put_contents($f['storage'].'/'.$photoPath,'<?php echo "synthetic";');req('GET',$photoUrl,404);file_put_contents($f['storage'].'/'.$photoPath,base64_decode($png));
$session=login('customer');try{$db->prepare("UPDATE users SET role='freelance_worker' WHERE user_id=?")->execute([$f['ids']['customer']]);req('GET','/auth/me',401,$session);}finally{$db->prepare("UPDATE users SET role='customer' WHERE user_id=?")->execute([$f['ids']['customer']]);}
echo "PASS: $checks Week 9 real upload/ownership/MIME/path/cache/cleanup/public-owner/session-role checks\n";
