<?php
/** Real Apache rules, not the PHP router. Requires run_week9_apache.ps1. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$f=json_decode(preg_replace('/^\xEF\xBB\xBF/','',file_get_contents(__DIR__.'/../../tmp/week9-fixture.json')),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Owned fixture required');
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED '.$label);$checks++;}
function request(string $path,int $expected):array{
 global $f;$headers=[];$c=curl_init('http://127.0.0.1:18119'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_PATH_AS_IS=>true,CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
 $body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
 check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Owned Apache marker');
 check((bool)preg_grep('/^Server: Apache\//i',$headers),'Actual Apache server header');
 check($status===$expected,$path.' expected '.$expected.' got '.$status);return ['body'=>$body,'headers'=>$headers];
}
foreach(['/.git/config','/.env','/%2egit/config','/backend/config/db_config.php','/backend/core/Auth.php','/backend/controllers/AuthController.php',
 '/backend/tests/week9_fixture.php','/backend/tools/prepare_week8_demo.php','/backend/services/JobHiringService.php','/backend/storage/uploads/secret.pdf',
 '/schema/001_create_users.sql','/schema/dump/demo_full.sql','/tmp/week9-fixture.json','/tmp/week9-apache/httpd.conf','/sessions/sess_test','/README.md','/CLAUDE.md','/secret.bak','/secret.sql','/secret.log','/secret.ini','/secret.env','/secret.dist','/secret.eml','/composer.json','/composer.lock','/sess_example'] as $path)request($path,403);
foreach(glob(__DIR__.'/../../schema/week*.sql') as $path)request('/schema/'.basename($path),403);
$r=request('/frontend/shared/api.js',200);check(in_array('X-Content-Type-Options: nosniff',$r['headers'],true),'nosniff');check(in_array('Referrer-Policy: same-origin',$r['headers'],true),'referrer policy');
check((bool)preg_grep('/^Cache-Control: no-cache/i',$r['headers']),'Frontend cache validation rule');
request('/frontend/Admin/Dashboard/index.html',200);request('/backend/api/auth/me',401);request('/backend/api/catalogue',200);
echo "PASS: $checks actual Apache private-path/SQL/internal-file/header/cache/public-API checks\n";
