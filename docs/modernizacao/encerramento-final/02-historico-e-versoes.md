# 02 — Histórico e Versões

| Artefato | Versão anterior | Versão harmonizada |
|---|---|---|
| `VERSION` | `1.32.0` | `1.32.0` |
| `package.json` | `1.32.0` | `1.32.0` |
| `package-lock.json` (raiz e `packages[""]`) | `1.30.0` (divergência corrigida) | `1.32.0` |
| `installer/setup.iss` | `1.32.0` | `1.32.0` |
| Manual PDF | `1.31.0` | `1.32.0` (`docs/manual/Manual-Amigo-Bicho-Fases-1-a-7-v1.32.0.pdf`) |

## Commits desta consolidação (`feature/final-consolidation-release`)
- `db42160` — `feat(ui): apply sidebar 3D Phase 4 (.menu-3d, .btn-3d-item, TomSelect dropdowns)`
- `68fb2d1` — `security(auth): block demo users in production, preserve existing passwords, add app:create-super-admin`
- `ecc4b5c` — `ci(release): harmonize package-lock version to 1.32.0 and enforce composer/npm audits and AdminAccountSecurityTest`
- Próximo commit — documentação final (`docs/modernizacao/encerramento-final/`) e manual PDF `v1.32.0`.

## Branch `main`
- `main` permaneceu intacta em `7e9620fae4d4ad0d6a937be51e137e67ed48c9d0` durante toda a execução desta branch (nenhum merge automático).
- PR #2: já incorporado ao histórico de `main`.
