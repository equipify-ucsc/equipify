param([string]$XamppRoot='C:/xampp1',[switch]$KeepServer)
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$php=Join-Path $XamppRoot 'php/php.exe'
$original=@{}
foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_TEST_PHP')){$original[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
$server=$null
Push-Location $root
try {
    $client=New-Object Net.Sockets.TcpClient
    try{$client.Connect('127.0.0.1',18087);$occupied=$true}catch{$occupied=$false}finally{$client.Dispose()}
    if($occupied){throw 'Port 18087 occupied. No existing service was stopped.'}
    $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_TEST_PHP=$php
    & $php backend/tests/week5_test.php
    if($LASTEXITCODE -ne 0){throw 'Week 5 backend failed.'}
    & $php backend/tests/week5_workflow_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 3 workflow failed.'}
    & $php backend/tests/week5_workflow_migration_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 3 migration upgrade failed.'}
    & $php backend/tests/week5_sanction_compatibility_test.php
    if($LASTEXITCODE -ne 0){throw 'Sanction state compatibility failed.'}
    & $php backend/tests/week5_sanction_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 4 sanctions failed.'}
    & $php backend/tests/week5_notification_migration_test.php
    if($LASTEXITCODE -ne 0){throw 'Notification legacy upgrade failed.'}
    & $php -d error_log=tmp/week5-notification-expected-errors.log backend/tests/week5_notification_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 6 notifications failed.'}
    node backend/tests/week5_notification_concurrency_test.js
    if($LASTEXITCODE -ne 0){throw 'Prompt 6 notification races failed.'}
    node backend/tests/week5_sanction_concurrency_test.js
    if($LASTEXITCODE -ne 0){throw 'Prompt 4 races failed.'}
    & $php backend/tests/week5_sanction_actor_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 4 actor revocation failed.'}
    node backend/tests/week5_concurrency_test.js
    if($LASTEXITCODE -ne 0){throw 'Week 5 concurrency failed.'}
    & $php backend/tests/week5_actor_transaction_test.php
    if($LASTEXITCODE -ne 0){throw 'Week 5 actor transaction tests failed.'}
    $f=Get-Content tmp/week5-fixture.json -Raw|ConvertFrom-Json
    if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$'){throw 'Expected guarded synthetic fixture.'}
    $env:EQUIPIFY_DB_NAME=$f.database
    $args=@('-d','disable_functions=mail','-d',('upload_tmp_dir="'+$root+'/tmp"'),'-d',('sys_temp_dir="'+$root+'/tmp"'),'-S','127.0.0.1:18087','-t',('"'+$root+'"'),('"'+$root+'/backend/tests/isolated_router.php"'))
    $server=Start-Process $php -ArgumentList $args -WindowStyle Hidden -WorkingDirectory $root -PassThru -RedirectStandardOutput "$root/tmp/week5-http-out.log" -RedirectStandardError "$root/tmp/week5-http-error.log"
    $ready=$false
    for($i=0;$i -lt 40;$i++){
        Start-Sleep -Milliseconds 150
        try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18087/frontend/shared/api.js -TimeoutSec 2;if($r.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{}
        if($server.HasExited){throw 'Isolated server exited.'}
    }
    if(!$ready){throw 'Isolated server did not start.'}
    & $php backend/tests/week5_http_test.php
    if($LASTEXITCODE -ne 0){throw 'Week 5 HTTP failed.'}
    & $php backend/tests/week5_workflow_http_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 3 HTTP failed.'}
    & $php backend/tests/week5_sanction_http_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 4 HTTP failed.'}
    & $php backend/tests/week5_area_access_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 5 fail-closed security failed.'}
    & $php backend/tests/week5_notification_http_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 6 notification HTTP failed.'}
    & $php backend/tests/week5_review_security_test.php
    if($LASTEXITCODE -ne 0){throw 'Prompt 7 security review failed.'}
    $f=Get-Content tmp/week5-fixture.json -Raw|ConvertFrom-Json
    $f|Add-Member php_pid $server.Id
    $f|Add-Member http_port 18087
    $f|ConvertTo-Json -Depth 6|Set-Content tmp/week5-active.json
    if($KeepServer){'Manual test server: http://127.0.0.1:18087 (synthetic only)';$server=$null}
} finally {
    if($null -ne $server -and !$server.HasExited){Stop-Process -Id $server.Id}
    foreach($key in $original.Keys){[Environment]::SetEnvironmentVariable($key,$original[$key],'Process')}
    Pop-Location
}
