param([string]$XamppRoot='C:/xampp1',[switch]$Test)
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$php=Join-Path $XamppRoot 'php/php.exe'
$old=@{}; foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_SENDMAIL_EXE')){$old[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
function PortBusy([int]$port){$socket=New-Object Net.Sockets.TcpClient;try{$socket.Connect('127.0.0.1',$port);return $true}catch{return $false}finally{$socket.Dispose()}}
Push-Location $root
try {
    if(PortBusy 18108){throw 'Port 18108 occupied; no existing server was stopped.'}
    $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_SENDMAIL_EXE=''
    if(!(PortBusy 13307)){
        $run=Join-Path $root ('tmp/master-review-db-'+[guid]::NewGuid().ToString('N'))
        $data=Join-Path $run 'mysql-data';New-Item -ItemType Directory -Path $run | Out-Null
        & (Join-Path $XamppRoot 'mysql/bin/mysql_install_db.exe') ('--datadir='+$data) --port=13307 *> (Join-Path $run 'init.log')
        if($LASTEXITCODE -ne 0){throw 'Isolated DB initialization failed'}
        $dbProcess=Start-Process (Join-Path $XamppRoot 'mysql/bin/mysqld.exe') -ArgumentList @('--no-defaults',('--datadir="'+$data+'"'),'--port=13307','--bind-address=127.0.0.1','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $run 'db-out.log') -RedirectStandardError (Join-Path $run 'db-error.log')
        @{pid=$dbProcess.Id;datadir=$data}|ConvertTo-Json|Set-Content tmp/week8-database-server.json
        for($i=0;$i -lt 40 -and !(PortBusy 13307);$i++){Start-Sleep -Milliseconds 200}
        if(!(PortBusy 13307)){throw 'Owned isolated DB did not start'}
    }
    # PHP verifies that even a reused DB listener has its datadir inside workspace tmp.
    if($Test){& $php backend/tests/week8_model_test.php;if($LASTEXITCODE -ne 0){throw 'Week 8 model checks failed'};& $php backend/tests/week8_model_test.php --legacy;if($LASTEXITCODE -ne 0){throw 'Week 8 legacy checks failed'}}
    & $php backend/tools/prepare_week8_demo.php;if($LASTEXITCODE -ne 0){throw 'Week 8 fixture failed'}
    $f=Get-Content tmp/week8-fixture.json -Raw|ConvertFrom-Json
    if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$'){throw 'Unsafe Week 8 fixture'}
    $env:EQUIPIFY_DB_NAME=$f.database
    $arguments=@('-d','disable_functions=mail','-S','127.0.0.1:18108','-t',('"'+$root+'"'),('"'+$root+'/backend/tests/isolated_router.php"'))
    $server=Start-Process $php -ArgumentList $arguments -WindowStyle Hidden -PassThru -WorkingDirectory $root -RedirectStandardOutput "$root/tmp/week8-http-out.log" -RedirectStandardError "$root/tmp/week8-http-error.log"
    $f|Add-Member -Force php_pid $server.Id;$f|ConvertTo-Json -Depth 8|Set-Content tmp/week8-fixture.json
    $ready=$false
    for($i=0;$i -lt 40;$i++){try{$response=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18108/frontend/shared/api.js -TimeoutSec 2;if($response.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{};Start-Sleep -Milliseconds 150}
    if(!$ready){throw 'Owned Week 8 HTTP fixture failed readiness'}
    if($Test){& $php backend/tests/week8_http_test.php;if($LASTEXITCODE -ne 0){throw 'Week 8 HTTP checks failed'};node backend/tests/week8_frontend_test.js;if($LASTEXITCODE -ne 0){throw 'Week 8 frontend checks failed'}}
    'READY: http://127.0.0.1:18108/frontend/Admin/Dashboard/index.html'
    'READY: http://127.0.0.1:18108/frontend/Area%20Manager/Dashboard/index.html'
    'Synthetic credentials: admin@week4.test / area_manager@week4.test / manager_foreign@week4.test / manager_empty@week8.test; password Week4-Test-Only!42'
} finally {foreach($key in $old.Keys){[Environment]::SetEnvironmentVariable($key,$old[$key],'Process')};Pop-Location}
