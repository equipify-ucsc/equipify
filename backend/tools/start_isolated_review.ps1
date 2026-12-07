param([string]$XamppRoot='C:/xampp1', [switch]$Resume)
$ErrorActionPreference='Stop'
$reviewRoot=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$reviewTmp=Join-Path $reviewRoot 'tmp'
$metadataFile=Join-Path $reviewTmp 'master-review-environment.json'
$processFile=Join-Path $reviewTmp 'master-review-processes.json'
$php=Join-Path $XamppRoot 'php/php.exe'
$httpd=Join-Path $XamppRoot 'apache/bin/httpd.exe'
$mysqld=Join-Path $XamppRoot 'mysql/bin/mysqld.exe'
foreach($binary in @($php,$httpd,$mysqld)){if(!(Test-Path -LiteralPath $binary)){throw "Missing XAMPP binary: $binary"}}
foreach($port in @(13307,18099)){
    $socket=New-Object System.Net.Sockets.TcpClient
    try{$socket.Connect('127.0.0.1',$port);$busy=$true}catch{$busy=$false}finally{$socket.Dispose()}
    if($busy){throw "Port $port is already in use. No existing service was stopped."}
}
if($Resume){
    $metadata=Get-Content -LiteralPath $metadataFile -Raw | ConvertFrom-Json
    if($metadata.database -notmatch '^equipify_review_test_[a-z0-9_]+$'){throw 'Unsafe review database name'}
    $dataPath=[IO.Path]::GetFullPath(($metadata.datadir -replace '\\+', '/'))
}else{
    $dataPath=Join-Path $reviewTmp ('master-review-db-'+[guid]::NewGuid().ToString('N')+'/mysql-data')
}
if(!$dataPath.StartsWith($reviewTmp+[IO.Path]::DirectorySeparatorChar,[StringComparison]::OrdinalIgnoreCase)){throw 'Review data directory must stay inside workspace tmp'}
$runPath=Split-Path $dataPath -Parent
New-Item -ItemType Directory -Path $runPath -Force | Out-Null
$old=@{}
foreach($key in @('EQUIPIFY_DB_PORT','EQUIPIFY_DB_NAME','EQUIPIFY_MAIL_ENABLE_SEND','EQUIPIFY_SENDMAIL_EXE')){$old[$key]=[Environment]::GetEnvironmentVariable($key,'Process')}
Push-Location $reviewRoot
try{
    if(!$Resume){
        New-Item -ItemType Directory -Path $dataPath -Force | Out-Null
        & (Join-Path $XamppRoot 'mysql/bin/mysql_install_db.exe') ('--datadir='+$dataPath) --port=13307 *> (Join-Path $runPath 'database-init.log')
        if($LASTEXITCODE -ne 0){throw 'Isolated database initialization failed'}
    }
    $mysqlProcess=Start-Process $mysqld -ArgumentList @('--no-defaults',('--datadir="'+$dataPath+'"'),'--port=13307','--bind-address=127.0.0.1','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runPath 'database-out.log') -RedirectStandardError (Join-Path $runPath 'database-errors.log')
    @{databasePid=$mysqlProcess.Id;datadir=$dataPath;root=$reviewRoot;phase='installing';dbPort=13307} | ConvertTo-Json | Set-Content -LiteralPath $processFile -Encoding UTF8
    $env:EQUIPIFY_DB_PORT='13307';$env:EQUIPIFY_MAIL_ENABLE_SEND='0';$env:EQUIPIFY_SENDMAIL_EXE=''
    $ready=$false
    for($attempt=0;$attempt -lt 40;$attempt++){
        $socket=New-Object System.Net.Sockets.TcpClient
        try{$socket.Connect('127.0.0.1',13307);$ready=$true}catch{}finally{$socket.Dispose()}
        if($ready){break};Start-Sleep -Milliseconds 200
    }
    if(!$ready){throw 'Owned database did not start; inspect its isolated logs'}
    if(!$Resume){
        $ErrorActionPreference='Continue'
        $installOutput=& $php backend/tools/prepare_isolated_review.php 2>&1;$installExit=$LASTEXITCODE
        $installOutput | Out-File (Join-Path $runPath 'schema-install.log') -Encoding utf8
        $ErrorActionPreference='Stop'
        if($installExit -ne 0){$installOutput;throw 'Isolated schema install failed'}
        $metadata=Get-Content -LiteralPath $metadataFile -Raw | ConvertFrom-Json
    }
    $env:EQUIPIFY_DB_NAME=$metadata.database
    $ErrorActionPreference='Continue'
    $auditOutput=& $php backend/tools/audit_isolated_schema.php 2>&1;$auditExit=$LASTEXITCODE
    $auditOutput | Out-File (Join-Path $runPath 'schema-audit.log') -Encoding utf8
    $ErrorActionPreference='Stop'
    if($auditExit -ne 0){$auditOutput;throw 'Isolated schema inventory failed'}
    $rootConfig=$reviewRoot.Replace('\','/');$xamppConfig=$XamppRoot.Replace('\','/');$runConfig=$runPath.Replace('\','/')
    $sessions=Join-Path $runPath 'sessions';New-Item -ItemType Directory -Path $sessions -Force | Out-Null
    $storage=Join-Path $runPath 'storage';New-Item -ItemType Directory -Path $storage -Force | Out-Null
    $storageConfig=$storage.Replace('\','/')
    $sessionsConfig=$sessions.Replace('\','/')
    # Generated outside application source: fail closed before any API bootstrap.
    $guardFile=Join-Path $runPath 'review-guard.php'
    $guard=@'
<?php
declare(strict_types=1);
$meta=json_decode(file_get_contents(__DIR__.'/../master-review-environment.json'),true);
$fail=static function():never { http_response_code(503); header('Content-Type: application/json'); exit('{"error":"Isolated review configuration rejected"}'); };
if (!is_array($meta) || !preg_match('/\Aequipify_review_test_[a-z0-9_]+\z/', $meta['database']??'')
    || getenv('EQUIPIFY_DB_PORT')!=='13307' || getenv('EQUIPIFY_DB_NAME')!==$meta['database']
    || getenv('EQUIPIFY_MAIL_ENABLE_SEND')!=='0' || getenv('EQUIPIFY_SENDMAIL_EXE')
    || realpath((string)getenv('EQUIPIFY_REVIEW_STORAGE'))!==realpath(__DIR__.'/storage')) $fail();
try {
    $probe=new PDO('mysql:host=127.0.0.1;port=13307;dbname='.$meta['database'], 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $identity=$probe->query('SELECT DATABASE(), @@port, @@datadir')->fetch(PDO::FETCH_NUM);
    if ($identity[0]!==$meta['database'] || (int)$identity[1]!==13307
        || realpath($identity[2])!==realpath($meta['datadir'])) $fail();
    $probe=null;
} catch (Throwable $e) { $fail(); }
'@
    [IO.File]::WriteAllText($guardFile,$guard,[Text.Encoding]::ASCII)
    $guardConfig=$guardFile.Replace('\','/')
    $config=@"
ServerRoot "$xamppConfig/apache"
Listen 127.0.0.1:18099
ServerName localhost:18099
PidFile "$runConfig/httpd.pid"
ErrorLog "$runConfig/apache-errors.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule env_module modules/mod_env.so
LoadFile "$xamppConfig/php/php8ts.dll"
LoadModule php_module "$xamppConfig/php/php8apache2_4.dll"
PHPIniDir "$xamppConfig/php"
php_admin_value upload_tmp_dir "$rootConfig/tmp"
php_admin_value sys_temp_dir "$rootConfig/tmp"
php_admin_value session.save_path "$sessionsConfig"
php_admin_value session.name "EQUIPIFY_REVIEW_SESSION"
php_admin_value disable_functions "mail"
php_admin_value auto_prepend_file "$guardConfig"
php_admin_value display_errors "0"
php_admin_value post_max_size "8M"
SetEnv EQUIPIFY_DB_PORT "13307"
SetEnv EQUIPIFY_DB_NAME "$($metadata.database)"
SetEnv EQUIPIFY_REVIEW_STORAGE "$storageConfig"
SetEnv EQUIPIFY_MAIL_ENABLE_SEND "0"
SetEnv EQUIPIFY_SENDMAIL_EXE ""
DocumentRoot "$rootConfig"
TypesConfig "$xamppConfig/apache/conf/mime.types"
DirectoryIndex index.html index.php
Header always set X-Equipify-Test-Database "$($metadata.database)"
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
<Directory />
    Require all denied
</Directory>
<Directory "$rootConfig">
    AllowOverride All
    Require all granted
</Directory>
"@
    $configFile=(Join-Path $runPath 'httpd.conf').Replace('\','/')
    [IO.File]::WriteAllText($configFile,$config,[Text.Encoding]::ASCII)
    $ErrorActionPreference='Continue'
    $syntax=& $httpd -t -f $configFile 2>&1;$syntaxExit=$LASTEXITCODE
    $ErrorActionPreference='Stop'
    if($syntaxExit -ne 0){$syntax;throw 'Isolated Apache config failed syntax check'}
    $apacheProcess=Start-Process $httpd -ArgumentList @('-f',('"'+$configFile+'"')) -WindowStyle Hidden -PassThru
    $processes=@{databasePid=$mysqlProcess.Id;apachePid=$apacheProcess.Id;datadir=$dataPath;config=$configFile;database=$metadata.database;root=$reviewRoot;httpPort=18099;dbPort=13307}
    $processes | ConvertTo-Json | Set-Content -LiteralPath $processFile -Encoding UTF8
    $ready=$false
    for($attempt=0;$attempt -lt 40;$attempt++){
        try{$response=Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:18099/backend/api/auth/me' -TimeoutSec 2}catch{$response=$_.Exception.Response}
        if($response -and $response.Headers['X-Equipify-Test-Database'] -eq $metadata.database){$ready=$true;break}
        Start-Sleep -Milliseconds 200
    }
    if(!$ready){throw 'Isolated Apache did not return the expected database marker'}
    'READY: http://localhost:18099/ (existing approved features only; full acceptance blocked)'
    'DATABASE: '+$metadata.database+' on isolated port 13307'
    'Synthetic account credentials: tmp/master-review-environment.json'
    'No original XAMPP configuration or original database was modified.'
}finally{
    foreach($key in $old.Keys){[Environment]::SetEnvironmentVariable($key,$old[$key],'Process')}
    Pop-Location
}
