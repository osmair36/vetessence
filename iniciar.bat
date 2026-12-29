@echo off
setlocal
title Amigo Bicho - Servidor

cd /d "%~dp0"
set "BASEDIR=%CD%"
set "APP_PORT=8181"
set "PHP="

echo.
echo  ========================================================================
echo    AMIGO BICHO - SISTEMA PARA CLINICA VETERINARIA E PET SHOP
echo    Iniciando Servidor Principal...
echo  ========================================================================
echo.

rem PRIORIDADE 1: runtime portatil integrado - pasta da instalacao
if exist "%BASEDIR%\runtime\php\php.exe" set "PHP=%BASEDIR%\runtime\php\php.exe"
if not "%PHP%"=="" goto :php_found

rem PRIORIDADE 2: runtime dentro da pasta installer - ambiente de desenvolvimento
if exist "%BASEDIR%\installer\runtime\php\php.exe" set "PHP=%BASEDIR%\installer\runtime\php\php.exe"
if not "%PHP%"=="" goto :php_found

rem PRIORIDADE 3: PHP 8.4 instalado via WinGet
for /d %%d in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4*") do (
    if exist "%%d\php.exe" set "PHP=%%d\php.exe"
)
if not "%PHP%"=="" goto :php_found

rem PRIORIDADE 4: PHP global no PATH do Windows
where php.exe >nul 2>&1
if %errorlevel%==0 set "PHP=php.exe"
if not "%PHP%"=="" goto :php_found

echo [ERRO] PHP 8.4 nao foi localizado no sistema.
echo Certifique-se de que a pasta runtime\php existe ou reinstale o Amigo Bicho.
echo.
pause
exit /b 1

:php_found
echo [OK] Motor PHP localizado: %PHP%

rem Verifica se o servidor ja esta rodando na porta 8181
"%PHP%" "%BASEDIR%\installer\bootstrap.php" --check-port=%APP_PORT%
if %errorlevel%==0 goto :already_running

rem Libera porta no Firewall se executado como administrador
netsh advfirewall firewall show rule name="Amigo Bicho Porta %APP_PORT%" >nul 2>&1
if not %errorlevel%==0 netsh advfirewall firewall add rule name="Amigo Bicho Porta %APP_PORT%" dir=in action=allow protocol=TCP localport=%APP_PORT% profile=any >nul 2>&1

rem Prepara ambiente, .env, banco SQLite, MyZap .env, IP de rede e atalho de terminal
echo [INFO] Preparando ambiente e validando banco de dados...
"%PHP%" -d memory_limit=512M "%BASEDIR%\installer\bootstrap.php" --prepare --port=%APP_PORT%
if not %errorlevel%==0 goto :prepare_error

rem Inicia o servico local MyZap ANTES do Laravel e aguarda health check em 127.0.0.1:3333
if not exist "%BASEDIR%\myzap\runtime\node\node.exe" goto :after_myzap
echo [INFO] Iniciando servico local de WhatsApp - MyZap 2.0...
call "%BASEDIR%\myzap\iniciar-myzap.bat"

:after_myzap
rem Agenda abertura do navegador assim que o servidor estiver pronto na porta 8181
start /b "" "%PHP%" "%BASEDIR%\installer\bootstrap.php" --open-browser --port=%APP_PORT%

echo [INFO] Servidor web iniciando na porta %APP_PORT%...
echo.
powershell -NoProfile -ExecutionPolicy Bypass -File "%BASEDIR%\installer\iniciar-servidor.ps1" -PhpExe "%PHP%" -BaseDir "%BASEDIR%" -Port %APP_PORT%

set "SRV_EXIT=%errorlevel%"
if exist "%BASEDIR%\myzap\parar-myzap.bat" call "%BASEDIR%\myzap\parar-myzap.bat" >nul 2>&1
echo.
echo [AVISO] O servidor foi encerrado com codigo %SRV_EXIT%.
pause
exit /b %SRV_EXIT%

:already_running
if exist "%BASEDIR%\myzap\runtime\node\node.exe" call "%BASEDIR%\myzap\iniciar-myzap.bat" >nul 2>&1
echo.
echo [OK] O servidor Amigo Bicho ja esta em execucao na porta %APP_PORT%.
echo Abrindo o sistema no navegador...
start "" "http://localhost:%APP_PORT%"
exit /b 0

:prepare_error
echo.
echo [ERRO] Falha ao preparar o ambiente do Amigo Bicho.
echo Verifique as mensagens acima e as permissoes da pasta %BASEDIR%.
echo.
pause
exit /b 1
