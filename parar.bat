@echo off
setlocal
cd /d "%~dp0"
set "BASEDIR=%CD%"

rem 1. Encerra SOMENTE o processo MyZap desta instalacao
if exist "%BASEDIR%\myzap\parar-myzap.bat" call "%BASEDIR%\myzap\parar-myzap.bat"

rem 2. Encerra SOMENTE o processo PHP do servidor Laravel cujo PID foi gravado pelo Amigo Bicho
if exist "%BASEDIR%\installer\parar-servidor.ps1" powershell -NoProfile -ExecutionPolicy Bypass -File "%BASEDIR%\installer\parar-servidor.ps1" -BaseDir "%BASEDIR%"

exit /b 0
