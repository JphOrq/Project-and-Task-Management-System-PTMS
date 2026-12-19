param(
    [string]$Php = 'php.exe',
    [string]$TaskName = 'PTMS deadline reminders'
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$spark = (Resolve-Path -LiteralPath (Join-Path $root 'spark')).Path
$phpPath = (Get-Command $Php -CommandType Application -ErrorAction Stop).Source

if (Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue) {
    throw "A scheduled task named '$TaskName' already exists. Check it before installing another schedule."
}

& $phpPath $spark ptms:reminders --dry-run
if ($LASTEXITCODE -ne 0) {
    throw 'The reminder check failed. No task was registered.'
}

$start = (Get-Date).Date.AddHours(8)
if ($start -le (Get-Date)) {
    $start = $start.AddDays(1)
}
$action = New-ScheduledTaskAction -Execute $phpPath -Argument ('"{0}" ptms:reminders' -f $spark) -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -Daily -At $start
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Minutes 30) `
    -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 15)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) `
    -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings `
    -Description 'Send PTMS project and task deadline reminders using the configured email service.' | Out-Null
Get-ScheduledTaskInfo -TaskName $TaskName | Select-Object TaskName, NextRunTime
