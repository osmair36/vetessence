# 12 — CI e Regressão

Workflow: `.github/workflows/phase1-ci.yml` — atualizado nesta consolidação para rodar também em `feature/final-consolidation-release` e `main`, com:
- `composer validate --strict` e `composer audit --no-interaction`;
- `npm ci --no-audit --no-fund`, `npm audit --omit=dev` e `npm run build:portal`;
- PHPUnit: Fase 1 (15 arquivos), Fase 3 (2 arquivos), Fase 4 (1 arquivo), Fase 5 (1 arquivo), Fase 7 (`Phase7FinalValidationTest`), Segurança de contas (`AdminAccountSecurityTest`) e Backup (`BackupExamAttachmentsTest`);
- Node: `tests/Pwa/service-worker.test.mjs` (10 testes);
- Job MySQL 8.0 InnoDB estrito (`DB_STRICT_MODE=true`): `migrate:fresh`, `rollback`, reaplicação + todas as suítes PHPUnit acima.

## Execução anterior de referência
- **Run #26 (`a5619e3`):** https://github.com/osmair36/vetessence/actions/runs/50828527736 — SQLite e MySQL 8.0: `success`.

## Branch protection em `main`
Configuração recomendada ao administrador do repositório no GitHub (*Settings → Branches → Branch protection rules → `main`*):
- Require a pull request before merging (mín. 1 aprovação);
- Require status checks to pass (`Testes (PHP 8.4 + SQLite)` e `Testes (PHP 8.4 + MySQL 8.0 InnoDB)`);
- Require branches to be up to date before merging;
- Require conversation resolution before merging;
- Do not allow force pushes / deletions.
