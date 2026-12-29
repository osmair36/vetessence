param(
    [Parameter(Mandatory = $true)][string]$BaseDir
)

$ErrorActionPreference = 'SilentlyContinue'
$base = $BaseDir.TrimEnd('\', '/')
$pidFile = Join-Path $base 'storage\logs\server.pid'

if (-not (Test-Path $pidFile)) {
    exit 0
}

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
exit 0
