# Rodar na maquina de build (precisa de internet) antes de empacotar/compilar o instalador.
# Baixa e valida (SHA-256):
#   1. Node.js LTS x64 fixado (v24.24.0 Krypton)
#   2. Dependencias npm de producao via npm ci --omit=dev
#   3. Navegador Chrome for Testing win64 fixado (159.0.8154.112)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$NodeVersion = if ($env:MYZAP_NODE_VERSION) { $env:MYZAP_NODE_VERSION } else { 'v24.24.0' }
if (-not $NodeVersion.StartsWith('v')) { $NodeVersion = "v$NodeVersion" }

$ChromeVersion = if ($env:MYZAP_CHROME_VERSION) { $env:MYZAP_CHROME_VERSION } else { '159.0.8154.112' }
$ExpectedChromeSha256 = if ($env:MYZAP_CHROME_SHA256) { $env:MYZAP_CHROME_SHA256.ToUpperInvariant() } elseif ($ChromeVersion -eq '159.0.8154.112') { '15213AFBF51B58D415731AD42D53FAC7E2151B534C4325C2B14C5899E9CA9F31' } else { '' }
$ChromeUrl = "https://storage.googleapis.com/chrome-for-testing-public/$ChromeVersion/win64/chrome-win64.zip"

$runtime = Join-Path $PSScriptRoot 'runtime'
$nodeDir = Join-Path $runtime 'node'
$nodeExe = Join-Path $nodeDir 'node.exe'
$browserDir = Join-Path $runtime 'browser'
$browserExe = Join-Path $browserDir 'chrome-win64\chrome.exe'
$manifestFile = Join-Path $runtime 'BUILD-MANIFEST.json'

New-Item -ItemType Directory -Force $runtime | Out-Null

# 1. Node.js LTS x64 fixado + verificacao SHA-256 oficial
$nodeSha256 = $null
if (-not (Test-Path $nodeExe)) {
    Write-Host "[1/4] Baixando Node.js $NodeVersion (win-x64)..."
    $name = "node-$NodeVersion-win-x64"
    $zip = Join-Path $env:TEMP "$name.zip"
    $url = "https://nodejs.org/dist/$NodeVersion/$name.zip"
    Invoke-WebRequest -Uri $url -OutFile $zip -UseBasicParsing

    $sums = (Invoke-WebRequest -Uri "https://nodejs.org/dist/$NodeVersion/SHASUMS256.txt" -UseBasicParsing).Content
    $expectedLine = ($sums -split "`n") | Where-Object { $_.Trim().EndsWith("  $name.zip") } | Select-Object -First 1
    if (-not $expectedLine) { throw "SHA-256 de $name.zip nao encontrado em SHASUMS256.txt." }
    $expectedHash = ($expectedLine.Trim() -split '\s+')[0].ToUpperInvariant()
    $actualHash = (Get-FileHash -Path $zip -Algorithm SHA256).Hash.ToUpperInvariant()
    if ($actualHash -ne $expectedHash) {
        Remove-Item -Force $zip -ErrorAction SilentlyContinue
        throw "Falha na verificacao SHA-256 do Node.js ($actualHash != $expectedHash)."
    }
    $nodeSha256 = $actualHash
    Write-Host "      SHA-256 Node.js validado: $nodeSha256"

    if (Test-Path $nodeDir) { Remove-Item -Recurse -Force $nodeDir }
    $extractTmp = Join-Path $runtime $name
    if (Test-Path $extractTmp) { Remove-Item -Recurse -Force $extractTmp }
    Expand-Archive -Path $zip -DestinationPath $runtime -Force
    Rename-Item -Path $extractTmp -NewName 'node'
    Remove-Item -Force $zip
} else {
    Write-Host "[1/4] Node.js portatil ja presente em $nodeExe ($(& $nodeExe -v))"
}

# 2. Chrome for Testing win64 fixado + registro/verificacao SHA-256
$chromeSha256 = $null
if (-not (Test-Path $browserExe)) {
    Write-Host "[2/4] Baixando Chrome for Testing $ChromeVersion (win64)..."
    $chromeZip = Join-Path $env:TEMP "chrome-win64-$ChromeVersion.zip"
    Invoke-WebRequest -Uri $ChromeUrl -OutFile $chromeZip -UseBasicParsing
    $chromeSha256 = (Get-FileHash -Path $chromeZip -Algorithm SHA256).Hash.ToUpperInvariant()
    if ($ExpectedChromeSha256 -and ($chromeSha256 -ne $ExpectedChromeSha256)) {
        Remove-Item -Force $chromeZip -ErrorAction SilentlyContinue
        throw "Falha na verificacao SHA-256 do Chrome for Testing ($chromeSha256 != $ExpectedChromeSha256)."
    }
    Write-Host "      SHA-256 Chrome for Testing: $chromeSha256"

    if (Test-Path $browserDir) { Remove-Item -Recurse -Force $browserDir }
    New-Item -ItemType Directory -Force $browserDir | Out-Null
    Expand-Archive -Path $chromeZip -DestinationPath $browserDir -Force
    Remove-Item -Force $chromeZip
    if (-not (Test-Path $browserExe)) {
        throw "Executavel $browserExe nao encontrado apos extracao do Chrome for Testing."
    }
    Set-Content -Path (Join-Path $browserDir 'SHA256SUMS.txt') -Value "$chromeSha256  chrome-win64-$ChromeVersion.zip" -Encoding ASCII
} else {
    Write-Host "[2/4] Chrome for Testing ja presente em $browserExe"
}

# 3. Dependencias npm de producao limpas via npm ci --omit=dev
Write-Host "[3/4] Instalando dependencias de producao (npm ci --omit=dev)..."
$env:Path = "$nodeDir;$env:Path"
$env:PUPPETEER_SKIP_DOWNLOAD = 'true'
$env:PUPPETEER_SKIP_CHROMIUM_DOWNLOAD = 'true'

Push-Location $PSScriptRoot
try {
    $npmCli = Join-Path $nodeDir 'node_modules\npm\bin\npm-cli.js'
    & $nodeExe $npmCli ci --omit=dev --no-fund --no-audit
    if ($LASTEXITCODE -ne 0) { throw "Falha em npm ci --omit=dev (exit $LASTEXITCODE)." }

    & $nodeExe $npmCli ls --depth=0 --omit=dev
    if ($LASTEXITCODE -ne 0) { throw "Arvore node_modules inconsistente (npm ls falhou)." }
} finally {
    Pop-Location
}

# 4. Grava manifesto de build e valida integridade completa
$manifest = [ordered]@{
    built_at = (Get-Date).ToString('o')
    node_version = (& $nodeExe -v).Trim()
    node_zip_sha256 = $nodeSha256
    chrome_version = $ChromeVersion
    chrome_url = $ChromeUrl
    chrome_zip_sha256 = $chromeSha256
    chrome_exe_sha256 = (Get-FileHash -Path $browserExe -Algorithm SHA256).Hash.ToUpperInvariant()
    node_exe_sha256 = (Get-FileHash -Path $nodeExe -Algorithm SHA256).Hash.ToUpperInvariant()
}
$manifest | ConvertTo-Json -Depth 4 | Set-Content -Path $manifestFile -Encoding UTF8

Write-Host "[4/4] Executando verificacao obrigatoria de build..."
& (Join-Path $PSScriptRoot 'verificar-build.ps1')
if ($LASTEXITCODE -ne 0) { throw 'Verificacao de build MyZap falhou.' }
Write-Host '[OK] MyZap pronto para execucao offline e empacotamento.'
