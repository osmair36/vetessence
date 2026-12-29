param(
    [Parameter(Mandatory = $true)][string]$BaseDir
)

$ErrorActionPreference = 'SilentlyContinue'
$base = $BaseDir.TrimEnd('\', '/')
$pidFile = Join-Path $base 'storage\logs\server.pid'
$schedulerPidFile = Join-Path $base 'storage\logs\scheduler.pid'
$schedulerStopFile = Join-Path $base 'storage\logs\scheduler.stop'

# 1. Encerra o servidor web principal (PID-targeted)
if (Test-Path $pidFile) {
    $rawPid = (Get-Content $pidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
    $targetPid = 0
    if ([int]::TryParse($rawPid, [ref]$targetPid) -and $targetPid -gt 0) {
        $proc = Get-CimInstance Win32_Process -Filter "ProcessId = $targetPid" -ErrorAction SilentlyContinue
        if ($proc -and ($proc.Name -ieq 'php.exe') -and ($proc.CommandLine -like '*server.php*')) {
            Stop-Process -Id $targetPid -Force -ErrorAction SilentlyContinue
            Write-Host "[OK] Servidor Amigo Bicho encerrado (PID $targetPid)."
        }
    }
    Remove-Item -Force $pidFile -ErrorAction SilentlyContinue
}

# 2. Encerra o Agendador Interno silencioso (PID-targeted)
if (Test-Path $schedulerPidFile) {
    Set-Content -Path $schedulerStopFile -Value 'stop' -Encoding ASCII -ErrorAction SilentlyContinue
    $rawSchedPid = (Get-Content $schedulerPidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
    $schedPid = 0
    if ([int]::TryParse($rawSchedPid, [ref]$schedPid) -and $schedPid -gt 0) {
        Start-Sleep -Milliseconds 1500
        $schedProc = Get-CimInstance Win32_Process -Filter "ProcessId = $schedPid" -ErrorAction SilentlyContinue
        if ($schedProc -and ($schedProc.Name -imatch '^php(-win)?\.exe$') -and ($schedProc.CommandLine -like '*scheduler:daemon*')) {
            Stop-Process -Id $schedPid -Force -ErrorAction SilentlyContinue
            Write-Host "[OK] Agendador interno Amigo Bicho encerrado (PID $schedPid)."
        }
    }
    Remove-Item -Force $schedulerPidFile -ErrorAction SilentlyContinue
    Remove-Item -Force $schedulerStopFile -ErrorAction SilentlyContinue
}

exit 0
