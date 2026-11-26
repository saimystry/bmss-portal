param([string]$PhpPath = 'C:\xampp\php\php.exe')
$ErrorActionPreference = 'Stop'
$taskRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
if (-not (Test-Path -LiteralPath $PhpPath -PathType Leaf)) { throw 'Set -PhpPath to the server PHP executable.' }
if ((Get-TimeZone).Id -ne 'Pakistan Standard Time') { throw 'This midnight schedule requires the server timezone to be Pakistan Standard Time (Asia/Karachi).' }
$taskScript = Join-Path $PSScriptRoot 'backup.php'
$storage = & $PhpPath $taskScript --directory
if ($LASTEXITCODE -ne 0) { throw 'Could not locate backup storage.' }
$taskHash = [System.Security.Cryptography.SHA256]::Create()
try { $taskSuffix = ([BitConverter]::ToString($taskHash.ComputeHash([Text.Encoding]::UTF8.GetBytes($taskRoot)))).Replace('-','').Substring(0,8) }
finally { $taskHash.Dispose() }
$taskName = "BMJS Daily Backup $taskSuffix"
$action = New-ScheduledTaskAction -Execute $PhpPath -Argument ('"' + $taskScript + '" --daily') -WorkingDirectory $taskRoot
$midnight = New-ScheduledTaskTrigger -Daily -At '00:00'
$startup = New-ScheduledTaskTrigger -AtStartup
$startup.Delay = 'PT2M'
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -WakeToRun -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 1) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 5) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger @($midnight,$startup) -Settings $settings -Principal $principal -Description 'BMJS: database backup at 00:00 Pakistan time; keep the latest three daily snapshots; catch up after downtime.' -Force | Out-Null
@{ task_name=$taskName; type='Windows Task Scheduler'; time='00:00'; timezone='Asia/Karachi'; unattended=$true; installed_at=(Get-Date).ToString('o') } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $storage 'schedule.json') -Encoding ASCII
Write-Output "Installed $taskName for 12 midnight Pakistan time, even when nobody is signed in."
# Create today's first snapshot now without replacing an existing midnight copy.
& $PhpPath $taskScript --daily
if ($LASTEXITCODE -ne 0) { throw 'The task was installed, but the first backup failed. Check database/storage availability.' }
