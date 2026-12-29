# Valida que o bundle offline do MyZap esta 100% completo e livre de segredos/sessoes de build.
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$errors = @()

$requiredFiles = @(
    'index.js',
    'config.js',
    'package.json',
    'package-lock.json',
    'lib\browser.js',
    'lib\auth.js',
    'lib\media-guard.js',
    'lib\session-manager.js',
    'scripts\gerar-env.js',
    'scripts\supervisor.js',
    'scripts\parar.js',
    'scripts\api.js',
    'runtime\node\node.exe',
    'runtime\browser\chrome-win64\chrome.exe',
    'node_modules\@wppconnect-team\wppconnect\package.json',
    'node_modules\express\package.json'
)

foreach ($rel in $requiredFiles) {
    $full = Join-Path $root $rel
    if (-not (Test-Path $full)) {
        $errors += "Arquivo obrigatorio ausente: myzap\$rel"
    }
}

# Impede vazamento de segredos/sessoes/logs da maquina de build para o instalador
$forbiddenFiles = @(
    '.env',
    'qrcode.png'
)
foreach ($rel in $forbiddenFiles) {
    $full = Join-Path $root $rel
    if (Test-Path $full) {
        $errors += "Arquivo sensivel/temporario proibido no pacote de build: myzap\$rel"
    }
}

foreach ($dirRel in @('tokens', 'logs')) {
    $dirFull = Join-Path $root $dirRel
    if (Test-Path $dirFull) {
        $items = Get-ChildItem -Path $dirFull -Force -ErrorAction SilentlyContinue
        if ($items.Count -gt 0) {
            $errors += "Diretorio myzap\$dirRel nao esta limpo (contem $($items.Count) item(ns))."
        }
    }
}

$stagingDir = Join-Path $root 'staging'
if (Test-Path $stagingDir) {
    $stagingItems = Get-ChildItem -Path $stagingDir -Force -ErrorAction SilentlyContinue | Where-Object { $_.Name -ne '.gitkeep' }
    if ($stagingItems.Count -gt 0) {
        $errors += "Diretorio myzap\staging contem arquivos temporarios ($($stagingItems.Count))."
    }
}

if ($errors.Count -gt 0) {
    Write-Host '[ERRO] Falha na verificacao de integridade do build MyZap:' -ForegroundColor Red
    foreach ($e in $errors) { Write-Host "  - $e" -ForegroundColor Red }
    exit 1
}

$nodeExe = Join-Path $root 'runtime\node\node.exe'
$jsFiles = Get-ChildItem -Path $root -Filter '*.js' -Recurse | Where-Object { $_.FullName -notmatch '\\(node_modules|runtime|tokens|logs|staging)\\' }
foreach ($js in $jsFiles) {
    & $nodeExe --check $js.FullName
    if ($LASTEXITCODE -ne 0) {
        Write-Host "[ERRO] Sintaxe JS invalida em $($js.FullName)" -ForegroundColor Red
        exit 1
    }
}

Write-Host "[OK] Build MyZap validado: Node $(& $nodeExe -v), Chrome for Testing empacotado, node_modules presente, $($jsFiles.Count) arquivos JS validos e 0 segredos/sessoes."
exit 0
