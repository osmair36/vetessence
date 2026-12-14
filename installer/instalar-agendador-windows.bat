@echo off
setlocal
title Amigo Bicho - Instalar Rotina Agendada Silenciosa no Windows

cd /d "%~dp0.."
set "BASEDIR=%CD%\"
set "VBS=%BASEDIR%executar_scheduler_silencioso.vbs"
set "WSCRIPT=%SystemRoot%\System32\wscript.exe"

if not exist "%VBS%" (
    echo [ERRO] Script silencioso nao encontrado: %VBS%
    pause
    exit /b 1
)

echo.
echo  ========================================================================
echo    AMIGO BICHO - AGENDADOR DE TAREFAS DO WINDOWS (MODO SILENCIOSO)
echo  ========================================================================
echo.
echo Registrando tarefa "AmigoBichoScheduler" em modo 100%% silencioso (sem janela preta)...
echo.

schtasks /Create /F /TN "AmigoBichoScheduler" /SC MINUTE /MO 1 /TR "\"%WSCRIPT%\" //B //Nologo \"%VBS%\"" /RU SYSTEM >nul 2>&1
if %errorlevel%==0 goto :ok_sys

echo Tentando registrar para o usuario atual...
schtasks /Create /F /TN "AmigoBichoScheduler" /SC MINUTE /MO 1 /TR "\"%WSCRIPT%\" //B //Nologo \"%VBS%\""
if not %errorlevel%==0 goto :fail

:ok_sys
echo.
echo [OK] Tarefa agendada "AmigoBichoScheduler" ativada em modo silencioso com sucesso!
echo Nenhuma tela preta sera exibida durante a execucao em segundo plano.
echo.
pause
exit /b 0

:fail
echo.
echo [ERRO] Nao foi possivel registrar a tarefa agendada. Execute este arquivo como Administrador.
echo.
pause
exit /b 1
