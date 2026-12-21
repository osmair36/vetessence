# 11 — Backup e Restauração

## Prova real executada em ambiente descartável (SQLite)
Script de verificação: criação de banco descartável com 2 tutores + anexo PDF privado de exame → `BackupService::createBackup()` → mutação real do registro 1 + exclusão real do registro 2 + exclusão física do PDF → `BackupService::restoreBackup()` → validação:

- `BACKUP_OK=true` (`drill_v132-2026-12-21_14-40-37_full.zip`, `1434` bytes, 2 anexos)
- `AFTER_MUTATION_TUTOR1=MUTADO_APOS_BACKUP`
- `AFTER_DELETE_COUNT=1`
- `PDF_EXISTS_BEFORE_RESTORE=false`
- `RESTORE_OK=true`
- `RESTORED_TUTOR1=Tutor Original` ✅
- `RESTORED_COUNT=2` ✅
- `RESTORED_INTEGRITY=ok` (`PRAGMA integrity_check`) ✅
- `PDF_EXISTS_AFTER_RESTORE=true` ✅
- `PDF_SHA256_MATCH=true` ✅
- `CORRUPT_BACKUP_REJECTED=true` (arquivo corrompido rejeitado com segurança) ✅

Estado SQLite: **APROVADO** (também coberto por `BackupExamAttachmentsTest`).
Estado MySQL (`mysqldump` + restore completo): **NÃO EXECUTADO** (exige servidor MySQL de homologação/produção).

## Proposta de RPO / RTO (a validar com a clínica)
- **RPO sugerido:** 24 horas (backup diário automático) ou 1 hora se houver replicação/binlog MySQL.
- **RTO sugerido:** até 30 minutos para restauração local SQLite / até 60 minutos para MySQL.
*(Valores propostos como referência operacional; não são SLA contratado.)*
