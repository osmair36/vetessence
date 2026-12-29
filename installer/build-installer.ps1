# Script oficial de build do instalador Windows Amigo Bicho (com MyZap 2.0 offline).
# Falha imediatamente se faltar qualquer componente obrigatorio (PHP, Node, node_modules, Chrome for Testing, vendor).
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$php = Join-Path $PSScriptRoot 'runtime\php\php.exe'
$iscc = 'C:\Users\osmair.silva\AppData\Local\Programs\Inno Setup 6\ISCC.exe'

Write-Host '[1/5] Validando bundle offline do MyZap 2.0...'
& (Join-Path $root 'myzap\verificar-build.ps1')
if ($LASTEXITCODE -ne 0) { throw 'Validacao MyZap falhou. Rode myzap\preparar.ps1 e limpe segredos/sessoes.' }

Write-Host '[2/5] Validando runtime PHP e dependencias Composer...'
$required = @(
    $php,
    (Join-Path $root 'vendor\autoload.php'),
    (Join-Path $root 'database\database.sqlite'),
    (Join-Path $root '.env.example'),
    (Join-Path $root 'iniciar.bat'),
    (Join-Path $root 'parar.bat'),
    $iscc
)
foreach ($f in $required) {
    if (-not (Test-Path $f)) { throw "Dependencia obrigatoria de build ausente: $f" }
}

Write-Host '[3/5] Consolidando SQLite WAL e limpando caches Laravel...'
& $php -r "(new PDO('sqlite:' . str_replace('\\', '/', '$root/database/database.sqlite')))->exec('PRAGMA wal_checkpoint(TRUNCATE);');"
& $php (Join-Path $root 'artisan') optimize:clear
if ($LASTEXITCODE -ne 0) { throw 'Falha em artisan optimize:clear.' }
& $php (Join-Path $root 'artisan') package:discover --ansi
if ($LASTEXITCODE -ne 0) { throw 'Falha em artisan package:discover.' }

Write-Host '[4/5] Compilando instalador Inno Setup 6...'
$isccLog = Join-Path $env:TEMP ('iscc-build-' + [guid]::NewGuid().ToString('N').Substring(0,8) + '.log')
try {
    & $iscc (Join-Path $PSScriptRoot 'setup.iss') | Tee-Object -FilePath $isccLog
    if ($LASTEXITCODE -ne 0) { throw 'Falha na compilacao do Inno Setup.' }

    Write-Host '[5/5] Auditando conteudo empacotado no instalador...'
    $nmCount = (Select-String -Path $isccLog -Pattern 'myzap\\node_modules\\' -ErrorAction SilentlyContinue).Count
    $nodeExeCount = (Select-String -Path $isccLog -Pattern 'myzap\\runtime\\node\\node\.exe' -ErrorAction SilentlyContinue).Count
    $chromeExeCount = (Select-String -Path $isccLog -Pattern 'myzap\\runtime\\browser\\chrome-win64\\chrome\.exe' -ErrorAction SilentlyContinue).Count

    Write-Host "      Arquivos empacotados: myzap\node_modules=$nmCount | node.exe=$nodeExeCount | chrome.exe=$chromeExeCount"
    if ($nmCount -lt 1000) { throw "FALHA DE EMPACOTAMENTO: myzap\node_modules ausente ou incompleto ($nmCount arquivos)." }
    if ($nodeExeCount -lt 1) { throw 'FALHA DE EMPACOTAMENTO: myzap\runtime\node\node.exe nao foi empacotado.' }
    if ($chromeExeCount -lt 1) { throw 'FALHA DE EMPACOTAMENTO: myzap\runtime\browser\chrome-win64\chrome.exe nao foi empacotado.' }
    Write-Host '[OK] Build do instalador concluido e auditado com sucesso.'
} finally {
    Remove-Item -Force $isccLog -ErrorAction SilentlyContinue
}
