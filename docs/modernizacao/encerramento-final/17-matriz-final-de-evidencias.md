# 17 — Matriz Final de Evidências

| Requisito | Componente / Arquivo | Teste / Evidência | Ambiente | Estado |
|---|---|---|---|---|
| Contas admin e seeders seguros (§3) | `config/demo.php`, `UserSeeder`, `DemoUserSeeder`, `DatabaseSeeder`, `CreateSuperAdminCommand` | `AdminAccountSecurityTest` (6/6, 23 asserções) | SQLite + CI MySQL 8.0 | APROVADO |
| `composer validate --strict` e `composer audit` (§4.1) | `composer.json`, `composer.lock` | 0 vulnerabilidades | Local + CI | APROVADO |
| `npm ci` e `npm audit --omit=dev` (§4.2) | `package.json`, `package-lock.json` | 0 vulnerabilidades de produção | Local + CI | APROVADO |
| `npm audit` (devDependencies `laravel-mix`) | `package-lock.json` | Avisos indiretos apenas de build | Local | PARCIAL |
| Harmonização de versões (§5) | `VERSION`, `package.json`, `package-lock.json`, `setup.iss`, manual PDF | Todos `1.32.0` | Repo | APROVADO |
| Sidebar 3D + Fase 4 (`.menu-3d`, `.btn-3d-item`, TomSelect) | `public/css/sidebar-3d.css`, `adminlte.blade.php` | Capturas Playwright (ligado, desligado, colapsado) | Chrome headless | APROVADO |
| Privacidade clínica, IDOR, OTP, sessão 30d | Policies, middleware, services | Suíte Fase 1 (15 arquivos) | SQLite + MySQL 8.0 | APROVADO |
| Concorrência real de horários e estoque | `PortalAppointmentService`, `OnlineReservationService` | `PortalSecurityDeepVerificationTest` | SQLite + MySQL 8.0 estrito | APROVADO |
| Webhooks anti-replay PIX/MP | `PaymentService`, `GenericPixPspProvider` | Testes com assinatura HMAC simulada | SQLite + MySQL 8.0 | APROVADO |
| MySQL 8.0 InnoDB migrations up/down | `database/migrations/*` | Docker 8.0.46 + CI | MySQL 8.0 estrito | APROVADO |
| MariaDB | — | Não testado | — | NÃO EXECUTADO |
| Backup & restauração (mutação + exclusão + PDF + zip corrompido) | `BackupService` | Drill real + `BackupExamAttachmentsTest` | SQLite descartável | APROVADO |
| Backup & restauração MySQL (`mysqldump`) | `BackupService` | Não executado | — | NÃO EXECUTADO |
| Acessibilidade automatizada (axe WCAG 2.2 AA) | 36 rotas | `@axe-core/playwright` (0 violações) | Chrome headless | APROVADO |
| Leitores de tela (NVDA/JAWS/VoiceOver/TalkBack) | — | Exige dispositivos/leitores reais | — | BLOQUEADO POR DEPENDÊNCIA EXTERNA |
| Desempenho laboratório local | 4 rotas críticas | Slow 4G + 4x CPU (LCP 1,7–2,8 s; CLS ≤ 0,0169) | `php -S` local | PARCIAL |
| Desempenho campo (CrUX / Lighthouse HTTPS) | — | Exige HTTPS público/tráfego | — | BLOQUEADO POR DEPENDÊNCIA EXTERNA |
| PWA SW + guarda first-activation + `no-store` | `public/sw.js`, `public/js/pwa.js` | 10/10 Node + `Phase5PwaTest` | Node + SQLite/MySQL | APROVADO |
| PWA em Android/iOS/Desktop físicos sob HTTPS | — | Exige hardware + HTTPS | — | BLOQUEADO POR DEPENDÊNCIA EXTERNA |
| Web Push / VAPID | — | Não implementado no código | — | NÃO EXECUTADO |
| PIX/PSP real (sandbox/produção) | — | Exige credenciais do PSP | — | BLOQUEADO POR DEPENDÊNCIA EXTERNA |
| WhatsApp Cloud API (Meta) real | — | Exige token/WABA | — | BLOQUEADO POR DEPENDÊNCIA EXTERNA |
| CI verde na branch `feature/final-consolidation-release` | `.github/workflows/phase1-ci.yml` | A executar após push desta branch | GitHub Actions | PARCIAL |
