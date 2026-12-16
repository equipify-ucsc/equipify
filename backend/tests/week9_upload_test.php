<?php
/** No DB/network. Storage tests use only a new workspace tmp directory. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../core/Upload.php';$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=');
foreach([null,[],['data'=>''],['data'=>'%%%'],['data'=>base64_encode('<?php echo "unsafe";')],['data'=>base64_encode('<svg onload="alert(1)"></svg>')]] as $input)check(is_string(Upload::prepare($input,Upload::IMAGES,2097152,'Photo')),'Invalid/empty/executable rejected');
check(is_string(Upload::prepare(['data'=>base64_encode(str_repeat('x',2097153))],Upload::IMAGES,2097152,'Photo')),'Raw limit');
check(is_string(Upload::prepare(['data'=>str_repeat('x',2800000)],Upload::IMAGES,2097152,'Photo')),'Encoded limit');
foreach(['../../secret.php','photo.php.png','photo.jpg.php','evil".png'] as $name){$p=Upload::prepare(['name'=>$name,'type'=>'text/html','data'=>base64_encode($png)],Upload::IMAGES,2097152,'Photo');check(is_array($p)&&$p['ext']==='png','Client filename/type ignored safely');}
foreach(['uploads/../../config/db_config.php','uploads/a.php','uploads/'.str_repeat('a',32).'.php.png','profile-photos/../x.png','uploads/'.str_repeat('a',32).'.png/extra'] as $path)check(!Upload::isStoredPath($path),'Traversal/name rejection');
// finfo identifies this PNG header; it is not a valid image.
$broken="\x89PNG\r\n\x1a\n".pack('N',13).'IHDR'.pack('NNCCCCC',1,1,8,2,0,0,0);
check(is_string(Upload::prepare(['data'=>base64_encode($broken)],Upload::IMAGES,2097152,'Photo')),'Malformed PNG rejected beyond MIME');
$tmp=realpath(__DIR__.'/../../tmp').'/week9-upload-'.bin2hex(random_bytes(6));mkdir($tmp,0700);
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME=equipify_week4_test_upload_only');putenv('EQUIPIFY_REVIEW_STORAGE='.$tmp);
$prepared=Upload::prepare(['data'=>base64_encode($png)],Upload::IMAGES,2097152,'Photo');
$one=Upload::store($prepared);$two=Upload::store($prepared);
check($one!==$two && Upload::isStoredPath($one),'Random unique server names');check(file_get_contents($tmp.'/'.$one)===$png,'Bytes persisted');
Upload::discard($one);Upload::discard($two);check(!is_file($tmp.'/'.$one)&&!is_file($tmp.'/'.$two),'Failure/discard cleanup');
echo "PASS: $checks Week 9 MIME/limits/filename/traversal/malformed/storage/cleanup checks\n";
