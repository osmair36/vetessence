# 10 — Banco de Dados e Migrations

- **SQLite (local / CI):** suíte consolidada de 21 arquivos (Fases 1, 3, 4, 5, 7 e Backup PDF) + `AdminAccountSecurityTest` (6 testes, 23 asserções) — **APROVADO**.
- **MySQL 8.0 InnoDB (modo estrito):**
  - Verificado em Docker (`8.0.46`) e GitHub Actions CI (`ubuntu-24.04` nativo).
  - `migrate:fresh`, `migrate:rollback --step=11` e reaplicação: **APROVADO**.
  - 136 tabelas, 0 não-InnoDB.
  - `PortalSecurityDeepVerificationTest` + `Phase7FinalValidationTest` em modo estrito (`DB_STRICT_MODE=true`): 13/13, 168 asserções — **APROVADO**.
  - `EXPLAIN` executado em 6 consultas críticas (todos usam índices; repetir com volume realista em homologação).
  - *Nota:* `.env.testing` local define `DB_STRICT_MODE=false`; o CI e a produção devem usar `DB_STRICT_MODE=true`.
- **MariaDB:** **NÃO EXECUTADO** — não é declarado como banco suportado para produção nesta versão.
