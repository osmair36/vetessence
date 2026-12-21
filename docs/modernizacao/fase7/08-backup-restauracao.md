# Backup e Restauração

- `BackupExamAttachmentsTest` (SQLite): backup `.zip` com PDFs privados de exames, remoção do PDF, `restoreBackup`, verificação de hash SHA-256 e do vínculo no banco — passou (local e CI).
- Execução manual em cópia descartável do banco semeado: `backup:database` gerou `backup-…_full.zip` (79039 bytes); `BackupService::restoreBackup()` retornou sucesso ("Base de dados e 1 documento(s) PDF de exames restaurados"); `PRAGMA integrity_check` = `ok`.

## Limitação desta evidência
No script manual a alteração simulada do nome do tutor não ficou visível antes da restauração (`MUTATED_TUTOR` continuou igual), portanto **a execução manual não prova que um dado alterado volta ao valor original**; a prova de recuperação de dados está apenas no teste PHPUnit (PDF removido e restaurado).

Backup/restauração de MySQL (mysqldump) não foi exercitado. Os backups de teste foram removidos de `storage/app/backups`.
