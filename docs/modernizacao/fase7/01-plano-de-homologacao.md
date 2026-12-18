# Fase 7 — Plano de Homologação

- Branch: `feature/phase7-final-validation` (base: `a75c13774685fbb83df4955499f24d2a2b0f2d2d`, Fase 6).
- `main` permanece em `905b3eb7a9eba5f99a1de47b935a7280336cd75c`. Nenhum merge, deploy ou alteração de dados reais.
- PR #2 não foi tocado.

## Escopo executado em ambiente local/CI
1. Acessibilidade WCAG 2.2 AA com `@axe-core/playwright` em 36 rotas (público, portal autenticado via OTP, admin).
2. Reflow a 320 px (equivalente a zoom 400%).
3. Desempenho em laboratório local (Slow 4G + CPU 4x, mediana de 3 execuções).
4. MySQL 8.0 InnoDB (Docker): migrations, rollback, `EXPLAIN`, PHPUnit.
5. Backup/restauração.
6. Auditorias `npm audit` e `composer audit`.
7. CI GitHub Actions (SQLite e MySQL 8.0).

## Fora do escopo por indisponibilidade de ambiente (ver 09 e 14)
PIX/PSP real, WhatsApp Cloud API real, Web Push/VAPID (não implementado), dispositivos físicos, leitores de tela, Lighthouse em HTTPS, MariaDB.

Arquivos: 01 plano · 02 evidências · 03 acessibilidade · 04 desempenho · 05 MySQL · 06 segurança · 07 fluxos · 08 backup · 09 integrações · 10 PWA · 11 CI · 12 riscos · 13 critérios · 14 limitações · 15 recomendações · 16 encerramento.
