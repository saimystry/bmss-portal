param([string]$PhpPath = 'C:\xampp\php\php.exe')
$ErrorActionPreference = 'Stop'
$projectPath = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
& (Join-Path $PSScriptRoot 'install-backup-task.ps1') -PhpPath $PhpPath
$hasher = [Security.Cryptography.SHA256]::Create()
try { $suffix = ([BitConverter]::ToString($hasher.ComputeHash([Text.Encoding]::UTF8.GetBytes($projectPath)))).Replace('-','').Substring(0,8) }
finally { $hasher.Dispose() }
$jobScript = Join-Path $PSScriptRoot 'monthly-vouchers.php'
$action = New-ScheduledTaskAction -Execute $PhpPath -Argument ('"' + $jobScript + '"') -WorkingDirectory $projectPath
# Run every day: payroll can trigger on days 20-28 or month end, and both jobs
# have their own idempotent windows and catch-up behavior.
$daily = New-ScheduledTaskTrigger -Daily -At '03:00'
$startup = New-ScheduledTaskTrigger -AtStartup
$startup.Delay = 'PT5M'
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 1) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 5)
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
Register-ScheduledTask -TaskName "BMSS Accounts Automation $suffix" -Action $action -Trigger @($daily,$startup) -Settings $settings -Principal $principal -Description 'Daily voucher/payroll scheduling with application-side windows and duplicate protection.' -Force | Out-Null
Write-Output 'Installed daily backup and Accounts tasks. Accounts checks run at 03:00 Pakistan time and after startup.'
