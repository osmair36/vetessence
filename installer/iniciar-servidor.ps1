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

New-Item -ItemType Directory -Force $logDir | Out-Null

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
}
