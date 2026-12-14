Option Explicit
' ========================================================================
' AMIGO BICHO - ROTINA DIARIA DE VACINAS SILENCIOSA (ZERO JANELA PRETA)
' Executa "vaccines:process-reminders" em segundo plano totalmente oculto
' ========================================================================
Dim fso, shell, baseDir, phpBin, artisanPath, cmd

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

baseDir = fso.GetParentFolderName(WScript.ScriptFullName) & "\"
artisanPath = baseDir & "artisan"
phpBin = ""

If fso.FileExists(baseDir & "runtime\php\php-win.exe") Then
    phpBin = baseDir & "runtime\php\php-win.exe"
ElseIf fso.FileExists(baseDir & "runtime\php\php.exe") Then
    phpBin = baseDir & "runtime\php\php.exe"
ElseIf fso.FileExists(baseDir & "installer\runtime\php\php-win.exe") Then
    phpBin = baseDir & "installer\runtime\php\php-win.exe"
ElseIf fso.FileExists(baseDir & "installer\runtime\php\php.exe") Then
    phpBin = baseDir & "installer\runtime\php\php.exe"
Else
    phpBin = "php.exe"
End If

If fso.FileExists(artisanPath) Then
    shell.CurrentDirectory = baseDir
    cmd = """" & phpBin & """ -d memory_limit=512M """ & artisanPath & """ vaccines:process-reminders"
    ' 0 = janela totalmente oculta, False = nao bloquear
    shell.Run cmd, 0, False
End If
