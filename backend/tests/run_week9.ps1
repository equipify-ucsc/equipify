param([string]$XamppRoot='C:/xampp1')
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$php=Join-Path $XamppRoot 'php/php.exe'
$socket=New-Object Net.Sockets.TcpClient
try{$socket.Connect('127.0.0.1',18109);throw 'Port 18109 occupied; no service stopped'}catch [Net.Sockets.SocketException]{}finally{$socket.Dispose()}
$old=@{};foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_REVIEW_STORAGE','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_SENDMAIL_EXE')){$old[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
Push-Location $root
try{
 $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_SENDMAIL_EXE=''
 # Requires the verified disposable MariaDB initialized by run_week8.ps1.
 & $php backend/tests/week9_fixture.php;if($LASTEXITCODE -ne 0){throw 'Fixture failed'}
 $f=Get-Content tmp/week9-fixture.json -Raw|ConvertFrom-Json
 if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$'){throw 'Unsafe fixture'}
 $env:EQUIPIFY_DB_NAME=$f.database;$env:EQUIPIFY_REVIEW_STORAGE=$f.storage
 $arguments=@('-d','disable_functions=mail','-d',('error_log="'+$root+'/tmp/week9-php-errors.log"'),'-S','127.0.0.1:18109','-t',('"'+$root+'"'),('"'+$root+'/backend/tests/isolated_router.php"'))
 $server=Start-Process $php -ArgumentList $arguments -WindowStyle Hidden -PassThru -WorkingDirectory $root -RedirectStandardOutput "$root/tmp/week9-http-out.log" -RedirectStandardError "$root/tmp/week9-http-error.log"
 $f|Add-Member -Force php_pid $server.Id;$f|ConvertTo-Json -Depth 8|Set-Content tmp/week9-fixture.json
 $ready=$false;for($i=0;$i -lt 40;$i++){try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18109/frontend/shared/api.js -TimeoutSec 2;if($r.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{};Start-Sleep -Milliseconds 150}
 if(!$ready){throw 'Owned Week 9 server failed readiness'}
 & $php backend/tests/week9_http_test.php;if($LASTEXITCODE -ne 0){throw 'Week 9 HTTP failed'}
 'READY: http://127.0.0.1:18109/ (synthetic only)'
}finally{foreach($key in $old.Keys){[Environment]::SetEnvironmentVariable($key,$old[$key],'Process')};Pop-Location}
