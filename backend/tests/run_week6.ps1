param([string]$XamppRoot='C:/xampp1',[switch]$Fresh)
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$php=Join-Path $XamppRoot 'php/php.exe'
$old=@{}
foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_SENDMAIL_EXE')){$old[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
Push-Location $root
try{
 $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_SENDMAIL_EXE=''
 $metadata='tmp/week6-fixture.json'
 $socket=New-Object Net.Sockets.TcpClient
 try{$socket.Connect('127.0.0.1',18106);$busy=$true}catch{$busy=$false}finally{$socket.Dispose()}
 if($busy){
  $prior=Get-Content $metadata -Raw|ConvertFrom-Json
  if($prior.database -notmatch '^equipify_week4_test_[a-z0-9_]+$' -or !$prior.php_pid){throw 'Unknown service on 18106; nothing stopped'}
  $marker=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18106/frontend/shared/api.js
  $process=Get-Process -Id $prior.php_pid
  if($marker.Headers['X-Equipify-Test-Database'] -ne $prior.database -or $process.Path -ne [IO.Path]::GetFullPath($php)){throw 'Server identity mismatch; nothing stopped'}
  Stop-Process -Id $process.Id
 }
 if($Fresh){& $php backend/tools/prepare_week6_demo.php --fresh}else{& $php backend/tools/prepare_week6_demo.php}
 if($LASTEXITCODE -ne 0){throw 'Week 6 fixture setup failed'}
 $f=Get-Content $metadata -Raw|ConvertFrom-Json
 if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$'){throw 'Unsafe fixture'}
 $env:EQUIPIFY_DB_NAME=$f.database
 $args=@('-d','disable_functions=mail','-d',('upload_tmp_dir="'+$root+'/tmp"'),'-d',('sys_temp_dir="'+$root+'/tmp"'),'-S','127.0.0.1:18106','-t',('"'+$root+'"'),('"'+$root+'/backend/tests/isolated_router.php"'))
 $server=Start-Process $php -ArgumentList $args -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root/tmp/week6-http-out.log" -RedirectStandardError "$root/tmp/week6-http-error.log"
 $f|Add-Member -Force php_pid $server.Id;$f|ConvertTo-Json -Depth 8|Set-Content $metadata
 $ready=$false
 for($i=0;$i -lt 40;$i++){try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18106/frontend/shared/api.js -TimeoutSec 2;if($r.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{};Start-Sleep -Milliseconds 150}
 if(!$ready){throw 'Week 6 server failed readiness; inspect ignored logs'}
 # Fresh fixtures are required for destructive backend checks. Reuse mode only
 # restarts the idempotent manual environment without resetting its accounts.
 if($Fresh){& $php backend/tests/week6_delivery_test.php;if($LASTEXITCODE -ne 0){throw 'Week 6 backend/HTTP tests failed'}}
 if($Fresh){& $php backend/tests/week6_contract_test.php;if($LASTEXITCODE -ne 0){throw 'Week 6 contract evidence tests failed'}}
 & $php backend/tools/prepare_week6_late_demo.php
 if($LASTEXITCODE -ne 0){throw 'Late scenario preparation failed'}
 # Watcher is isolated, read-only on deliveries, and stops when fixture metadata changes.
 # Reusing this runner retains a matching live checker rather than spawning duplicates.
 $current=Get-Content $metadata -Raw|ConvertFrom-Json
 $alertConfig=($env:EQUIPIFY_DELIVERY_DEADLINE_SOURCE+'|'+$env:EQUIPIFY_DELIVERY_MANAGER_SOURCE+'|'+$env:EQUIPIFY_DELIVERY_GRACE_MINUTES)
 $enabled=$env:EQUIPIFY_DELIVERY_DEADLINE_SOURCE -eq 'scheduled_end_at' -and $env:EQUIPIFY_DELIVERY_MANAGER_SOURCE -eq 'assigned_by'
 $checker=$null
 if($current.PSObject.Properties.Name -contains 'alert_pid'){
  $candidate=Get-CimInstance Win32_Process -Filter "ProcessId=$($current.alert_pid)" -ErrorAction SilentlyContinue
  if($candidate -and $candidate.ExecutablePath -eq [IO.Path]::GetFullPath($php) -and $candidate.CommandLine.Contains($root+'/backend/tools/check_delivery_alerts.php')){$checker=$candidate}
 }
 if($checker -and (!$enabled -or $current.alert_config -ne $alertConfig)){Stop-Process -Id $checker.ProcessId;$checker=$null}
 if($enabled -and !$checker){
  $checker=Start-Process $php -ArgumentList @(('"'+$root+'/backend/tools/check_delivery_alerts.php"'),'--watch') -WindowStyle Hidden -PassThru -RedirectStandardOutput "$root/tmp/week6-alert-out.log" -RedirectStandardError "$root/tmp/week6-alert-error.log"
  $current|Add-Member -Force alert_pid $checker.Id
  $current|Add-Member -Force alert_config $alertConfig
  $current|ConvertTo-Json -Depth 8|Set-Content $metadata
 }
 'READY: http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html (isolated synthetic logistics only)'
}finally{foreach($key in $old.Keys){[Environment]::SetEnvironmentVariable($key,$old[$key],'Process')};Pop-Location}
