; ============================================================
; Amigo Bicho - Script Inno Setup 6
; Gera instalador executável (.exe) para Windows 10 e 11
; Inclui PHP 8.4 portátil + MyZap 2.0 (Node.js LTS + node_modules + Chrome for Testing)
; Suporte a Servidor Local e Terminais em Rede — 100% offline pós-instalação
; ============================================================

#define AppName "Amigo Bicho"
#define AppVersion "1.41.0"
#define AppPublisher "Amigo Bicho - Clínica Veterinária"
#define AppURL "https://github.com/osmair36/vetessence"
#define AppExeName "iniciar.bat"

[Setup]
AppId={{E6F7A8B9-C0D1-4E2F-A3B4-5C6D7E8F9A0B}
AppName={#AppName}
AppVersion={#AppVersion}
AppPublisher={#AppPublisher}
AppPublisherURL={#AppURL}
AppSupportURL={#AppURL}
AppUpdatesURL={#AppURL}
DefaultDirName=C:\Amigo Bicho
DefaultGroupName={#AppName}
AllowNoIcons=yes
PrivilegesRequired=admin
OutputDir=dist
OutputBaseFilename=AmigoBicho-Instalador-v{#AppVersion}
Compression=lzma2/normal
SolidCompression=yes
WizardStyle=modern
SetupIconFile=..\public\amigo-bicho.ico
UninstallDisplayIcon={app}\public\amigo-bicho.ico
MinVersion=10.0

[Languages]
Name: "brazilianportuguese"; MessagesFile: "compiler:Languages\BrazilianPortuguese.isl"

[Tasks]
Name: "desktopicon"; Description: "Criar atalho na Área de Trabalho"; GroupDescription: "Atalhos adicionais:"; Flags: checkedonce
Name: "startmenu"; Description: "Criar pasta no Menu Iniciar"; GroupDescription: "Atalhos adicionais:"; Flags: checkedonce

[InstallDelete]
; Remove caches compilados e pacotes removidos de versoes anteriores antes de copiar a nova versao
; NUNCA apaga database\database.sqlite, .env, myzap\.env nem myzap\tokens\
Type: files; Name: "{app}\bootstrap\cache\*.php"
Type: files; Name: "{app}\storage\framework\views\*.php"
Type: filesandordirs; Name: "{app}\vendor\simplesoftwareio"

[Files]
; Aplicação Amigo Bicho completa com dependências vendor (sem arquivos de dev/build nem segredos)
; As pastas myzap\node_modules, myzap\runtime\node e myzap\runtime\browser sao incluidas explicitamente abaixo
; para nao sofrerem efeito do Exclude global de node_modules da raiz do Laravel.
Source: "..\\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs; \
  Excludes: ".git\*,.git,.github\*,node_modules\*,installer\dist\*,installer\runtime\*,scratch\*,tests\*,*.log,*.zip,storage\logs\*,storage\framework\cache\*,storage\framework\sessions\*,storage\framework\views\*,storage\app\backups\*,bootstrap\cache\*.php,database\database.sqlite,database\*.bak*,.env,.env.dusk*,.env.testing,server_info.txt,Amigo Bicho - Terminal.url,composer.phar,.phpunit.result.cache,myzap\.env,myzap\tokens\*,myzap\logs\*,myzap\staging\*,myzap\files-received\*,myzap\qrcode.png,myzap\*.pid,myzap\*.lock,myzap\node_modules\*,myzap\runtime\node\*,myzap\runtime\browser\*"

; Dependências npm de produção do MyZap 2.0 (7.000+ arquivos, 100% offline)
Source: "..\myzap\node_modules\*"; DestDir: "{app}\myzap\node_modules"; Flags: ignoreversion recursesubdirs createallsubdirs

; Runtime Node.js LTS portátil do MyZap 2.0 (incluindo npm interno)
Source: "..\myzap\runtime\node\*"; DestDir: "{app}\myzap\runtime\node"; Flags: ignoreversion recursesubdirs createallsubdirs

; Navegador Chrome for Testing portátil do MyZap 2.0 (100% offline)
Source: "..\myzap\runtime\browser\*"; DestDir: "{app}\myzap\runtime\browser"; Flags: ignoreversion recursesubdirs createallsubdirs

; Base de dados: só copia se não existir, protegendo dados de re-instalações e atualizações
Source: "..\database\database.sqlite"; DestDir: "{app}\database"; Flags: onlyifdoesntexist

; Arquivo de ambiente inicial com SQLite pré-configurado
Source: "..\.env.example"; DestDir: "{app}"; DestName: ".env"; Flags: onlyifdoesntexist

; Motor PHP portátil 8.4 Thread Safe integrado
Source: "runtime\php\*"; DestDir: "{app}\runtime\php"; Flags: ignoreversion recursesubdirs createallsubdirs

[Dirs]
; Permissões de escrita restritas exclusivamente às pastas de dados e sessões (princípio do menor privilégio)
Name: "{app}\storage"; Permissions: users-modify
Name: "{app}\storage\logs"; Permissions: users-modify
Name: "{app}\storage\app\backups"; Permissions: users-modify
Name: "{app}\storage\app\private"; Permissions: users-modify
Name: "{app}\storage\app\private\exam-attachments"; Permissions: users-modify
Name: "{app}\storage\app\public"; Permissions: users-modify
Name: "{app}\storage\framework\cache"; Permissions: users-modify
Name: "{app}\storage\framework\cache\data"; Permissions: users-modify
Name: "{app}\storage\framework\sessions"; Permissions: users-modify
Name: "{app}\storage\framework\views"; Permissions: users-modify
Name: "{app}\bootstrap\cache"; Permissions: users-modify
Name: "{app}\database"; Permissions: users-modify
Name: "{app}\myzap\tokens"; Permissions: users-modify
Name: "{app}\myzap\logs"; Permissions: users-modify
Name: "{app}\myzap\staging"; Permissions: users-modify
Name: "{app}\myzap\files-received"; Permissions: users-modify

[Icons]
; Atalhos no Menu Iniciar e Desktop
Name: "{group}\{#AppName} (Servidor)"; Filename: "{app}\iniciar.bat"; WorkingDir: "{app}"; IconFilename: "{app}\public\amigo-bicho.ico"
Name: "{group}\Encerrar {#AppName} (Servidor)"; Filename: "{app}\parar.bat"; WorkingDir: "{app}"; IconFilename: "{app}\public\amigo-bicho.ico"
Name: "{group}\Conectar Terminal em Rede"; Filename: "{app}\Conectar ao Amigo Bicho (Terminal).bat"; WorkingDir: "{app}"; IconFilename: "{app}\public\amigo-bicho.ico"
Name: "{group}\Desinstalar {#AppName}"; Filename: "{uninstallexe}"
Name: "{commondesktop}\{#AppName} (Servidor)"; Filename: "{app}\iniciar.bat"; WorkingDir: "{app}"; IconFilename: "{app}\public\amigo-bicho.ico"; Tasks: desktopicon

[Run]
; Encerra apenas instancias anteriores do proprio Amigo Bicho antes de configurar (PID-targeted)
Filename: "{app}\parar.bat"; Flags: runhidden waituntilterminated; WorkingDir: "{app}"

; Configura o banco, permissões, .env exclusivo do MyZap, firewall e ambiente pós-cópia
Filename: "{app}\installer\instalar.bat"; Description: "Configurar ambiente do sistema e rede"; Flags: runhidden waituntilterminated; WorkingDir: "{app}"

; Opção para iniciar o servidor imediatamente ao finalizar o assistente
Filename: "{app}\iniciar.bat"; Description: "Iniciar o Servidor {#AppName} agora"; Flags: postinstall nowait runascurrentuser shellexec; WorkingDir: "{app}"

[UninstallRun]
; Encerra SOMENTE os processos iniciados pelo Amigo Bicho (PID gravado + HTTP /shutdown do MyZap)
; NUNCA usa taskkill /IM php.exe ou node.exe generico
Filename: "{app}\parar.bat"; Flags: runhidden waituntilterminated; WorkingDir: "{app}"; RunOnceId: "StopAmigoBicho"
Filename: "netsh.exe"; Parameters: "advfirewall firewall delete rule name=""Amigo Bicho Porta 8181"""; Flags: runhidden; RunOnceId: "DelFirewallNew"
Filename: "netsh.exe"; Parameters: "advfirewall firewall delete rule name=""Amigo Bicho (Porta 8181)"""; Flags: runhidden; RunOnceId: "DelFirewallOld"

[Code]
procedure CurStepChanged(CurStep: TSetupStep);
begin
  if CurStep = ssPostInstall then
  begin
    ForceDirectories(ExpandConstant('{app}\storage\logs'));
    ForceDirectories(ExpandConstant('{app}\storage\app\backups'));
    ForceDirectories(ExpandConstant('{app}\storage\app\private'));
    ForceDirectories(ExpandConstant('{app}\storage\app\private\exam-attachments'));
    ForceDirectories(ExpandConstant('{app}\storage\app\public'));
    ForceDirectories(ExpandConstant('{app}\storage\framework\cache\data'));
    ForceDirectories(ExpandConstant('{app}\storage\framework\sessions'));
    ForceDirectories(ExpandConstant('{app}\storage\framework\views'));
    ForceDirectories(ExpandConstant('{app}\bootstrap\cache'));
    ForceDirectories(ExpandConstant('{app}\database'));
    ForceDirectories(ExpandConstant('{app}\myzap\tokens'));
    ForceDirectories(ExpandConstant('{app}\myzap\logs'));
    ForceDirectories(ExpandConstant('{app}\myzap\staging'));
    ForceDirectories(ExpandConstant('{app}\myzap\files-received'));
  end;
end;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
var
  Answer: Integer;
begin
  if CurUninstallStep = usPostUninstall then
  begin
    if not UninstallSilent then
    begin
      Answer := MsgBox(
        'Deseja REMOVER também os dados locais da clínica (banco de dados, sessão do WhatsApp MyZap, arquivos e backups)?' + #13#10 + #13#10 +
        'Clique em NÃO (recomendado) para preservar seus dados e backups para uma reinstalação futura.',
        mbConfirmation,
        MB_YESNO or MB_DEFBUTTON2
      );
      if Answer = IDYES then
      begin
        DelTree(ExpandConstant('{app}\myzap\tokens'), True, True, True);
        DelTree(ExpandConstant('{app}\myzap\logs'), True, True, True);
        DelTree(ExpandConstant('{app}\myzap\staging'), True, True, True);
        DeleteFile(ExpandConstant('{app}\myzap\.env'));
        DelTree(ExpandConstant('{app}\database'), True, True, True);
        DelTree(ExpandConstant('{app}\storage'), True, True, True);
      end;
    end;
  end;
end;
