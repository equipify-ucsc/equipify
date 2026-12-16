param([string]$XamppRoot='C:/xampp1')
$ErrorActionPreference='Stop'
$reviewRoot=(Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$metadataPath=Join-Path $reviewRoot 'tmp/master-review-processes.json'
$owned=Get-Content -LiteralPath $metadataPath -Raw | ConvertFrom-Json
function Normalize-ReviewPath([string]$value){return $value.Replace('\','/').Replace('//','/').ToLowerInvariant()}
$expectedRoot=(Normalize-ReviewPath $reviewRoot)+'/tmp/'
if((Normalize-ReviewPath $owned.datadir) -notlike ($expectedRoot+'*') -or $owned.dbPort -ne 13307){throw 'Unsafe review ownership metadata'}
$database=Get-CimInstance Win32_Process -Filter ('ProcessId='+$owned.databasePid)
if($database){
    $command=Normalize-ReviewPath $database.CommandLine
    if($database.Name -ne 'mysqld.exe' -or !$command.Contains((Normalize-ReviewPath $owned.datadir)) -or !$command.Contains('--port=13307')){throw 'Database process identity changed; no process stopped'}
}
$apache=$null
if($owned.apachePid){$apache=Get-CimInstance Win32_Process -Filter ('ProcessId='+$owned.apachePid)}
if($apache){
    if($apache.Name -ne 'httpd.exe' -or !(Normalize-ReviewPath $apache.CommandLine).Contains((Normalize-ReviewPath $owned.config))){throw 'Apache process identity changed; no process stopped'}
    $children=Get-CimInstance Win32_Process -Filter ('ParentProcessId='+$owned.apachePid) | Where-Object {$_.Name -eq 'httpd.exe'}
    Invoke-CimMethod -InputObject $apache -MethodName Terminate | Out-Null
    foreach($child in $children){Invoke-CimMethod -InputObject $child -MethodName Terminate -ErrorAction SilentlyContinue | Out-Null}
}
if($database){
    & (Join-Path $XamppRoot 'mysql/bin/mysqladmin.exe') --no-defaults --host=127.0.0.1 --port=13307 --user=root shutdown
    if($LASTEXITCODE -ne 0){throw 'Owned review database did not shut down gracefully'}
}
'Stopped only the verified isolated review services. Databases and logs are retained.'
