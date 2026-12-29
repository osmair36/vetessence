param(
    [Parameter(Mandatory = $true)][string]$PhpExe,
    [Parameter(Mandatory = $true)][string]$BaseDir,
    [int]$Port = 8181
)

$ErrorActionPreference = 'Stop'
$base = $BaseDir.TrimEnd('\', '/')
$publicDir = Join-Path $base 'public'
$serverPhp = Join-Path $base 'server.php'
$logDir = Join-Path $base 'storage\logs'
$pidFile = Join-Path $logDir 'server.pid'
$schedulerPidFile = Join-Path $logDir 'scheduler.pid'
$schedulerStopFile = Join-Path $logDir 'scheduler.stop'

New-Item -ItemType Directory -Force $logDir | Out-Null

# Inicia o Agendador Interno silencioso (via php-win.exe -> ZERO janela de console)
$schedulerProc = $null
$phpDir = Split-Path -Parent $PhpExe
$phpWin = Join-Path $phpDir 'php-win.exe'
$schedulerBin = if (Test-Path $phpWin) { $phpWin } else { $PhpExe }

$schedulerAlreadyRunning = $false
if (Test-Path $schedulerPidFile) {
    $existingSchedPid = 0
    $rawSchedPid = (Get-Content $schedulerPidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
    if ([int]::TryParse($rawSchedPid, [ref]$existingSchedPid) -and $existingSchedPid -gt 0) {
        $existingSchedProc = Get-CimInstance Win32_Process -Filter "ProcessId = $existingSchedPid" -ErrorAction SilentlyContinue
        if ($existingSchedProc -and ($existingSchedProc.Name -imatch '^php(-win)?\.exe$') -and ($existingSchedProc.CommandLine -like '*scheduler:daemon*')) {
            $schedulerAlreadyRunning = $true
        }
    }
}

if (-not $schedulerAlreadyRunning) {
    if (Test-Path $schedulerStopFile) {
        Remove-Item -Force $schedulerStopFile -ErrorAction SilentlyContinue
    }
    try {
        $schedArgs = @('-d', 'memory_limit=256M', 'artisan', 'scheduler:daemon')
        $schedulerProc = Start-Process -FilePath $schedulerBin -ArgumentList $schedArgs -WorkingDirectory $base -WindowStyle Hidden -PassThru
        Write-Host "[OK] Agendador interno Amigo Bicho iniciado silenciosamente (PID $($schedulerProc.Id))."
    } catch {
        Write-Warning "[AVISO] Nao foi possivel iniciar o agendador interno automaticamente: $($_.Exception.Message)"
    }
}

$argList = @(
    '-d', 'memory_limit=512M',
    '-d', 'upload_max_filesize=256M',
    '-d', 'post_max_size=256M',
    '-d', 'max_execution_time=120',
    '-S', "0.0.0.0:$Port",
    '-t', 'public',
    'server.php'
)

$proc = Start-Process -FilePath $PhpExe -ArgumentList $argList -WorkingDirectory $base -NoNewWindow -PassThru
Set-Content -Path $pidFile -Value $proc.Id -Encoding ASCII

try {
    $proc.WaitForExit()
    exit $proc.ExitCode
} finally {
    if (Test-Path $pidFile) {
        $saved = (Get-Content $pidFile -ErrorAction SilentlyContinue | Select-Object -First 1)
        if ($saved -eq [string]$proc.Id) {
            Remove-Item -Force $pidFile -ErrorAction SilentlyContinue
        }
    }

    if ($schedulerProc -and (-not $schedulerProc.HasExited)) {
        try {
            Set-Content -Path $schedulerStopFile -Value 'stop' -Encoding ASCII -ErrorAction SilentlyContinue
            $schedulerProc.WaitForExit(3000) | Out-Null
            if (-not $schedulerProc.HasExited) {
                Stop-Process -Id $schedulerProc.Id -Force -ErrorAction SilentlyContinue
            }
        } catch {}
    }
}
