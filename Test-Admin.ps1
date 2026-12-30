# Run in a dedicated PowerShell process from a local checkout.
param([string]$XamppRoot = 'C:\xampp', [switch]$TestOnly)
$ErrorActionPreference = 'Stop'
$php = Join-Path $XamppRoot 'php/php.exe'
$mysql = Join-Path $XamppRoot 'mysql'
$server = Join-Path $mysql 'bin/mysqld.exe'
$client = Join-Path $mysql 'bin/mysql.exe'
$admin = Join-Path $mysql 'bin/mysqladmin.exe'
foreach ($file in @($php,$server,$client,$admin)) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) { throw "Missing $file. Specify -XamppRoot." }
}
foreach ($port in 13307,18090) {
    if ([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners().Port -contains $port) {
        throw "Port $port is occupied. No service was stopped."
    }
}
$run = Join-Path $PSScriptRoot ('tmp/admin-' + [guid]::NewGuid().ToString('N'))
$data = Join-Path $run 'data'
$connection = @('--no-defaults','--protocol=tcp','-h127.0.0.1','-P13307','-uroot')
$settings = @{
    EQUIPIFY_DB_PORT='13307'
    EQUIPIFY_MAIL_TRANSPORT='file'
    EQUIPIFY_MAIL_DIRECTORY=(Join-Path $run 'mail')
    EQUIPIFY_MAIL_FROM='test@example.test'
    EQUIPIFY_MAIL_ENABLE_SEND='0'
    EQUIPIFY_SENDMAIL_EXE=''
    EQUIPIFY_DB_NAME=''
}
$old = @{}
$db = $null
$owned = $false
Push-Location $PSScriptRoot
try {
    foreach ($key in $settings.Keys) {
        $old[$key] = [Environment]::GetEnvironmentVariable($key,'Process')
        [Environment]::SetEnvironmentVariable($key,$settings[$key],'Process')
    }
    New-Item -ItemType Directory -Path $run | Out-Null
    $installer = Join-Path $mysql 'bin/mysql_install_db.exe'
    if (Test-Path $installer) {
        & $installer "--datadir=$data"
        if ($LASTEXITCODE) { throw 'MariaDB initialization failed.' }
    } else {
        # Stock XAMPP packages ship a bootstrap template instead of the installer.
        $template = Join-Path $mysql 'backup'
        if (!(Test-Path "$template/mysql") -or !(Test-Path "$template/ibdata1")) {
            throw 'Missing XAMPP factory bootstrap files. Existing data will not be used.'
        }
        New-Item -ItemType Directory -Path $data | Out-Null
        Copy-Item "$template/mysql" $data -Recurse
        Copy-Item "$template/ibdata1" $data
    }
    $options = @('--no-defaults', "--basedir=`"$mysql`"", "--datadir=`"$data`"",
        '--port=13307','--bind-address=127.0.0.1','--event-scheduler=OFF','--console')
    $db = Start-Process $server -ArgumentList $options -PassThru -WindowStyle Hidden -RedirectStandardError "$run/server.log"
    for ($i=0; $i -lt 80; $i++) {
        if ($db.HasExited) { throw "MariaDB stopped. See $run/server.log" }
        Start-Sleep -Milliseconds 250
        $actual = & $client @connection -N -B --raw -e 'SELECT @@datadir' 2>$null
        if ($LASTEXITCODE -eq 0 -and $actual) {
            if ([IO.Path]::GetFullPath($actual).TrimEnd('\') -ne $data) { throw 'Unexpected server directory.' }
            $owned = $true
            break
        }
    }
    if (!$owned) { throw "MariaDB startup timed out. See $run/server.log" }
    foreach ($test in 'mailer','email_format','operations') {
        $log = & $php -d disable_functions=mail "backend/tests/${test}_test.php"
        $log | Write-Host
        if ($LASTEXITCODE) { throw "$test failed" }
    }
    if (($log -join "`n") -notmatch 'PASS operations on (equipify_week4_test_[a-z0-9_]+)$') { throw 'No verified fixture.' }
    $env:EQUIPIFY_DB_NAME = $Matches[1]
    if (!$TestOnly) {
        Write-Host 'Open http://127.0.0.1:18090/frontend/Admin/Login/index.html'
        Write-Host 'Open http://127.0.0.1:18090/frontend/Area%20Manager/Login/index.html'
        Write-Host 'Use admin@week4.test or area_manager@week4.test with Week4-Test-Only!42'
        Write-Host 'Press Ctrl+C to end the demo.'
        & $php -d disable_functions=mail -S 127.0.0.1:18090 backend/tests/isolated_router.php
        if ($LASTEXITCODE) { throw 'PHP server stopped with an error.' }
    }
} finally {
    if ($db -and !$db.HasExited -and $owned) {
        & $admin @connection shutdown
    }
    foreach ($key in $old.Keys) { [Environment]::SetEnvironmentVariable($key,$old[$key],'Process') }
    Pop-Location
    Write-Host "Test files retained in $run"
}
