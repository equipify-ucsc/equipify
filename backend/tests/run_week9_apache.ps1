param([string]$XamppRoot='C:/xampp1')
$ErrorActionPreference='Stop'
$root=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path.Replace('\','/')
$xampp=$XamppRoot.Replace('\','/')
$f=Get-Content "$root/tmp/week9-fixture.json" -Raw|ConvertFrom-Json
if($f.database -notmatch '^equipify_week4_test_[a-z0-9_]+$' -or !$f.storage){throw 'Owned fixture required'}
$socket=New-Object Net.Sockets.TcpClient
try{$socket.Connect('127.0.0.1',18119);throw 'Port occupied; nothing stopped'}catch [Net.Sockets.SocketException]{}finally{$socket.Dispose()}
$run="$root/tmp/week9-apache";New-Item -ItemType Directory -Force $run|Out-Null
$sessions="$root/tmp/week4-sessions/$($f.database)";New-Item -ItemType Directory -Force $sessions|Out-Null
$config=@"
ServerRoot "$xampp/apache"
Listen 127.0.0.1:18119
ServerName localhost
PidFile "$run/httpd.pid"
ErrorLog "$run/error.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule env_module modules/mod_env.so
LoadFile "$xampp/php/php8ts.dll"
LoadModule php_module "$xampp/php/php8apache2_4.dll"
PHPIniDir "$xampp/php"
DocumentRoot "$root"
TypesConfig "$xampp/apache/conf/mime.types"
DirectoryIndex index.html index.php
SetEnv EQUIPIFY_DB_PORT 13307
SetEnv EQUIPIFY_DB_NAME $($f.database)
SetEnv EQUIPIFY_REVIEW_STORAGE "$($f.storage.Replace('\','/'))"
SetEnv EQUIPIFY_MAIL_ENABLE_SEND 0
SetEnv EQUIPIFY_SENDMAIL_EXE ""
Header always set X-Equipify-Test-Database "$($f.database)"
php_admin_value session.save_path "$sessions"
php_admin_value upload_tmp_dir "$run"
php_admin_value sys_temp_dir "$run"
php_admin_value error_log "$run/php-errors.log"
php_admin_value disable_functions "mail"
<FilesMatch "\.php$">
 SetHandler application/x-httpd-php
</FilesMatch>
<Directory "$root">
 AllowOverride All
 Require all granted
</Directory>
"@
[IO.File]::WriteAllText("$run/httpd.conf",$config,(New-Object Text.UTF8Encoding $false))
$ErrorActionPreference='Continue'
& "$xampp/apache/bin/httpd.exe" -t -f "$run/httpd.conf" *> "$run/syntax.log"
$code=$LASTEXITCODE;$ErrorActionPreference='Stop'
Get-Content "$run/syntax.log";if($code -ne 0){throw 'Apache syntax check failed'}
$p=Start-Process "$xampp/apache/bin/httpd.exe" -ArgumentList @('-f',('"'+$run+'/httpd.conf"')) -WindowStyle Hidden -PassThru -RedirectStandardOutput "$run/out.log" -RedirectStandardError "$run/stderr.log"
@{pid=$p.Id;port=18119;database=$f.database}|ConvertTo-Json|Set-Content "$run/server.json"
$ready=$false;for($i=0;$i -lt 40;$i++){try{$r=Invoke-WebRequest -UseBasicParsing http://127.0.0.1:18119/frontend/shared/api.js -TimeoutSec 2;if($r.Headers['X-Equipify-Test-Database'] -eq $f.database){$ready=$true;break}}catch{};Start-Sleep -Milliseconds 150}
if(!$ready){throw 'Owned Apache failed readiness'}
'READY: isolated Apache on http://127.0.0.1:18119; no production database'
