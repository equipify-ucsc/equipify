param([string]$XamppRoot='C:/xampp1',[switch]$Fresh,[switch]$Test)
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path;$php=Join-Path $XamppRoot 'php/php.exe'
$old=@{};foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_REVIEW_STORAGE','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_SENDMAIL_EXE')){$old[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
Push-Location $root
try{
 $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_SENDMAIL_EXE=''
 $metadata='tmp/week7-fixture.json'
 try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18107/frontend/shared/api.js -TimeoutSec 2;$occupied=$true}catch{$occupied=$false}
 if($occupied){
  $f=Get-Content $metadata -Raw|ConvertFrom-Json;$serverProcess=Get-Process -Id $f.php_pid
  if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$' -or $r.Headers['X-Equipify-Test-Database'] -ne $f.database -or $serverProcess.Path -ne [IO.Path]::GetFullPath($php)){throw 'Unknown server; nothing stopped'}
  $serverProcess.Kill()
 }
 if($Fresh){& $php backend/tools/prepare_week6_demo.php --week7 --fresh}else{& $php backend/tools/prepare_week6_demo.php --week7}
 if($LASTEXITCODE -ne 0){throw 'Week 7 base fixture failed'}
 & $php backend/tools/prepare_week7_demo.php
 if($LASTEXITCODE -ne 0){throw 'Week 7 demo failed'}
 $f=Get-Content $metadata -Raw|ConvertFrom-Json;$env:EQUIPIFY_DB_NAME=$f.database;$env:EQUIPIFY_REVIEW_STORAGE=$f.storage
 $args=@('-d','disable_functions=mail','-S','127.0.0.1:18107','-t',('"'+$root+'"'),('"'+$root+'/backend/tests/isolated_router.php"'))
 $server=Start-Process $php -ArgumentList $args -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root/tmp/week7-http-out.log" -RedirectStandardError "$root/tmp/week7-http-error.log"
 $f|Add-Member -Force php_pid $server.Id;$f|ConvertTo-Json -Depth 8|Set-Content $metadata
 $ready=$false;for($i=0;$i -lt 40;$i++){try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18107/frontend/shared/api.js -TimeoutSec 2;if($r.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{};Start-Sleep -Milliseconds 150}
 if(!$ready){throw 'Week 7 server failed readiness'}
 if($Test){
  & $php -d error_log=tmp/week7-expected-errors.log backend/tests/week7_model_test.php;if($LASTEXITCODE -ne 0){throw 'Week 7 model/security failed'}
  node backend/tests/week7_race_test.js;if($LASTEXITCODE -ne 0){throw 'Week 7 races failed'}
  & $php backend/tests/week7_http_test.php;if($LASTEXITCODE -ne 0){throw 'Week 7 HTTP/security failed'}
 }
 'READY: http://127.0.0.1:18107/frontend/Area%20Manager/Delivery%20Personnel/index.html (isolated synthetic Week 7)'
}finally{foreach($key in $old.Keys){[Environment]::SetEnvironmentVariable($key,$old[$key],'Process')};Pop-Location}
