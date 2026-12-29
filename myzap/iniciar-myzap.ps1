# Inicia o MyZap em segundo plano, sem janela, e aguarda /health com limite de tempo.
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$node = Join-Path $root 'runtime\node\node.exe'
if (-not (Test-Path $node)) {
    Write-Error "Runtime Node.js nao encontrado em $node. Execute preparar.ps1 na maquina de build."
    exit 1
}

# Garante .env exclusivo desta instalacao com segredos CSPRNG
& $node (Join-Path $root 'scripts\gerar-env.js') | Out-Null

# Evita herdar variavel PORT generica do processo pai (ex.: iniciar.bat)
Remove-Item Env:PORT -ErrorAction SilentlyContinue

# Le porta configurada no myzap/.env (padrao 3333)
$port = 3333
$envFile = Join-Path $root '.env'
if (Test-Path $envFile) {
    foreach ($line in (Get-Content $envFile)) {
        if ($line -match '^\s*PORT\s*=\s*(\d+)\s*$') {
            $port = [int]$Matches[1]
            break
        }
    }
}

$healthUrl = "http://127.0.0.1:$port/health"

function Test-MyZapHealth {
    try {
        $resp = Invoke-WebRequest -Uri $healthUrl -TimeoutSec 2 -UseBasicParsing -ErrorAction Stop
        return ($resp.StatusCode -eq 200)
    } catch {
        return $false
    }
}

if (Test-MyZapHealth) {
    Write-Host "[OK] Servico MyZap ja esta ativo em 127.0.0.1:$port."
    exit 0
}

$logDir = Join-Path $root 'logs'
New-Item -ItemType Directory -Force $logDir | Out-Null
$bootErrLog = Join-Path $logDir 'supervisor-boot.err.log'
Remove-Item -Force $bootErrLog -ErrorAction SilentlyContinue

Start-Process -FilePath $node -ArgumentList 'scripts\supervisor.js' -WorkingDirectory $root -WindowStyle Hidden -RedirectStandardError $bootErrLog

$ready = $false
for ($i = 0; $i -lt 50; $i++) {
    Start-Sleep -Milliseconds 500
    if (Test-MyZapHealth) {
        $ready = $true
        break
    }
}

if ($ready) {
    Write-Host "[OK] Servico MyZap iniciado e respondendo em 127.0.0.1:$port."
    exit 0
} else {
    Write-Warning "[AVISO] O servico MyZap nao respondeu ao health check em 25 segundos. Verifique myzap\logs\myzap.log."
    if ((Test-Path $bootErrLog) -and ((Get-Item $bootErrLog).Length -gt 0)) {
        Write-Host '[DIAGNOSTICO] Erro inicial do supervisor MyZap:' -ForegroundColor Yellow
        Get-Content $bootErrLog | Select-Object -First 20 | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
    }
    exit 0
}
