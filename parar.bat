@echo off
setlocal
cd /d "%~dp0"
set "BASEDIR=%CD%\"

rem 1. Encerra SOMENTE o processo MyZap desta instalacao (HTTP /shutdown + PID registrado)
if exist "%BASEDIR%myzap\parar-myzap.bat" (
    call "%BASEDIR%myzap\parar-myzap.bat"
)

rem 2. Encerra SOMENTE o processo PHP do servidor Laravel cujo PID foi gravado pelo Amigo Bicho
if exist "%BASEDIR%storage\logs\server.pid" (
    powershell -NoProfile -ExecutionPolicy Bypass -Command ^
        "$pidFile = '%BASEDIR%storage\logs\server.pid'; " ^
        "$targetPid = [int](Get-Content $pidFile -ErrorAction SilentlyContinue | Select-Object -First 1); " ^
        "if ($targetPid -gt 0) { " ^
        "  $proc = Get-CimInstance Win32_Process -Filter \"ProcessId = $targetPid\" -ErrorAction SilentlyContinue; " ^
        "  if ($proc -and $proc.Name -ieq 'php.exe' -and ($proc.CommandLine -like '*server.php*')) { " ^
        "    Stop-Process -Id $targetPid -Force -ErrorAction SilentlyContinue; " ^
        "    Write-Host ('[OK] Servidor Amigo Bicho encerrado (PID ' + $targetPid + ').'); " ^
        "  } " ^
        "} " ^
        "Remove-Item -Force $pidFile -ErrorAction SilentlyContinue"
)

exit /b 0
