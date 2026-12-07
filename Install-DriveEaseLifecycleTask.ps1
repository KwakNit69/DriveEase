$ErrorActionPreference = 'Stop'

# Installs the local job that applies DriveEase time-based lifecycle rules,
# including the one-hour missed-pickup cancellation. Run while signed in.
$php = 'C:\xampp\php\php-win.exe'
if (!(Test-Path -LiteralPath $php)) {
    throw 'XAMPP PHP was not found at C:\xampp\php\php-win.exe.'
}

$taskName = 'DriveEase reminders'
$scriptPath = Join-Path $PSScriptRoot 'backend\cron\rental-lifecycle.php'
$action = New-ScheduledTaskAction `
    -Execute $php `
    -Argument ('"' + $scriptPath + '"') `
    -WorkingDirectory $PSScriptRoot
$trigger = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date).AddMinutes(1) `
    -RepetitionInterval (New-TimeSpan -Minutes 1)
$settings = New-ScheduledTaskSettingsSet `
    -StartWhenAvailable `
    -MultipleInstances IgnoreNew `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 5)
$identity = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$principal = New-ScheduledTaskPrincipal `
    -UserId $identity `
    -LogonType Interactive `
    -RunLevel Limited

Register-ScheduledTask `
    -TaskName $taskName `
    -Action $action `
    -Trigger $trigger `
    -Settings $settings `
    -Principal $principal `
    -Description 'DriveEase time-based reminders and one-hour missed-pickup cancellations.' `
    -Force | Out-Null
Write-Host 'DriveEase lifecycle task installed. It runs every minute while you are signed in.' -ForegroundColor Green
