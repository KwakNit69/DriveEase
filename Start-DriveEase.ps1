$ErrorActionPreference = 'Stop'
$xamppRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$apacheBinary = Join-Path $xamppRoot 'apache/bin/httpd.exe'
$mysqlBinary = Join-Path $xamppRoot 'mysql/bin/mysqld.exe'
$mysqlConfig = Join-Path $xamppRoot 'mysql/bin/my.ini'

foreach ($binary in @($apacheBinary, $mysqlBinary)) {
    if (!(Test-Path -LiteralPath $binary)) {
        throw "XAMPP executable not found: $binary. Keep DriveEase inside XAMPP's htdocs folder."
    }
}

if (!(Get-Process mysqld -ErrorAction SilentlyContinue)) {
    $mysqlArguments = @(
        "--defaults-file=`"$mysqlConfig`""
        '--standalone'
    )
    Start-Process `
        -FilePath $mysqlBinary `
        -ArgumentList $mysqlArguments `
        -WorkingDirectory (Split-Path $mysqlBinary) `
        -WindowStyle Hidden
}
if (!(Get-Process httpd -ErrorAction SilentlyContinue)) {
    Start-Process `
        -FilePath $apacheBinary `
        -WorkingDirectory (Split-Path $apacheBinary) `
        -WindowStyle Hidden
}

$healthUrl = 'http://localhost/DriveEase/backend/api/health.php'
$ready = $false
for ($attempt = 0; $attempt -lt 15; $attempt++) {
    try {
        $health = Invoke-RestMethod -Uri $healthUrl -TimeoutSec 3
        if ($health.ok -eq $true) {
            $ready = $true
            break
        }
    } catch {
        # Keep waiting while the local services start.
    }
    Start-Sleep -Seconds 1
}
if (!$ready) {
    throw 'DriveEase did not become ready. Check Apache and MySQL in the XAMPP Control Panel and their error logs.'
}
Write-Host `
    'DriveEase is ready: http://localhost/DriveEase/' `
    -ForegroundColor Green
