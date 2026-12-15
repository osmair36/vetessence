Option Explicit
' ========================================================================
' AMIGO BICHO - EXECUTOR 100% SILENCIOSO DO AGENDADOR (ZERO JANELA PRETA)
' Chama php-win.exe + "artisan scheduler:run-silent" (execucao in-process,
' sem sub-processos cmd.exe ou php.exe) com janela totalmente oculta (0).
' ========================================================================
Dim fso, shell, baseDir, phpBin, artisanPath, cmd

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

baseDir = fso.GetParentFolderName(WScript.ScriptFullName) & "\"
artisanPath = baseDir & "artisan"
phpBin = ""

If fso.FileExists(baseDir & "runtime\php\php-win.exe") Then
    phpBin = baseDir & "runtime\php\php-win.exe"
ElseIf fso.FileExists(baseDir & "installer\runtime\php\php-win.exe") Then
    phpBin = baseDir & "installer\runtime\php\php-win.exe"
ElseIf fso.FileExists(baseDir & "runtime\php\php.exe") Then
    phpBin = baseDir & "runtime\php\php.exe"
ElseIf fso.FileExists(baseDir & "installer\runtime\php\php.exe") Then
    phpBin = baseDir & "installer\runtime\php\php.exe"
Else
    phpBin = "php-win.exe"
End If

If fso.FileExists(artisanPath) Then
    shell.CurrentDirectory = baseDir
    cmd = """" & phpBin & """ -d memory_limit=512M """ & artisanPath & """ scheduler:run-silent"
    ' 0 = janela totalmente oculta, False = nao bloquear
    shell.Run cmd, 0, False
End If
