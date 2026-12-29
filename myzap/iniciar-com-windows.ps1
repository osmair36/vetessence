# Cria um atalho na pasta Inicializar do usuario atual (nao exige administrador)
$shell = New-Object -ComObject WScript.Shell
$link = $shell.CreateShortcut((Join-Path ([Environment]::GetFolderPath('Startup')) 'MyZap Amigo Bicho.lnk'))
$link.TargetPath = 'powershell.exe'
$link.Arguments = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$PSScriptRoot\iniciar-myzap.ps1`""
$link.WorkingDirectory = $PSScriptRoot
$link.WindowStyle = 7
$link.Save()
Write-Host 'MyZap configurado para iniciar junto com o Windows.'
