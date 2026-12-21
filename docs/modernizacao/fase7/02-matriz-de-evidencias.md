# Matriz de Evidências

| Item | Evidência | Resultado |
|---|---|---|
| CI GitHub Actions run #24 | https://github.com/osmair36/vetessence/actions/runs/50345083845 (commit `82d2621`) | Jobs SQLite e MySQL 8.0: `success` (todos os steps) |
| PHPUnit SQLite local (21 arquivos) | execução local | 130 testes, 1631 asserções, OK |
| Node (Service Worker + guarda de reload do `pwa.js`) | `node --test tests/Pwa/service-worker.test.mjs` | 10 de 10 |
| axe WCAG 2.2 AA | Playwright, 36 rotas | 0 violações (execução final) |
| Zoom 400% (320 px) | Playwright | overflow 0 px em `/`, `/loja`, `/portal/login`, `/offline` |
| MySQL 8.0.46 estrito (Docker) | migrate:fresh, rollback 11 passos, migrate | OK; 136 tabelas, todas InnoDB |
| MySQL PHPUnit | `PortalSecurityDeepVerificationTest` + `Phase7FinalValidationTest` com `DB_STRICT_MODE=true` | 13 testes, 168 asserções, OK |
| Backup/restore | `BackupExamAttachmentsTest` + script manual | ver 08 |

Observação: a primeira rodada completa em MySQL (sem `DB_STRICT_MODE=true`, pois `.env.testing` traz `false`) teve 1 falha (NOT NULL de `shared_with_tutor`). Com modo estrito o teste passa e o CI usa modo estrito.
