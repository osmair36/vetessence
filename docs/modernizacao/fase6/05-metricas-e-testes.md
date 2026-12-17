# Fase 6 — Métricas e Testes

## 1. Ambiente e limitações

Medições locais: Windows, PHP 8.4.27, SQLite `:memory:`, massa pequena (3 pets, 12 produtos, 6 serviços). **São medições reais de contagem de queries e bytes**, mas **não** são Core Web Vitals. LCP/INP/CLS em dispositivos reais, Lighthouse/CrUX e tempo de resposta sob carga **não foram medidos** e dependem de homologação com HTTPS. Tempos em ms do benchmark local variaram muito entre execuções e não são usados como métrica.

## 2. Queries por rota (antes → depois)

| Rota | Antes | Depois |
| --- | ---: | ---: |
| `/` | 25 | 8 |
| `/loja` | 26 | 11 |
| `/loja/produto/{id}` | 26 | 8 |
| `/loja/carrinho` | 22 | 4 |
| `/offline` | 2 | 1 |
| `/instalar-app` | 6 | 0 |
| `/portal/login` | 11 | 0 |
| `/portal/dashboard` | 34 | 19 |
| `/portal/pets` | 15 | 4 |
| `/portal/pets/{id}` | 23 | 8 |
| `/portal/pets/{id}/saude` | 39 | 31 |
| `/portal/appointments` | 19 | 8 |
| `/portal/documentos` | 27 | 8 |
| `/portal/exams` | 19 | 5 |
| `/portal/loja` | 31 | 12 |
| `/portal/pedidos` | 22 | 9 |
| `/portal/notificacoes` | 18 | 5 |
| **Total (17 rotas)** | **365** | **~165** |

`/portal/pets/{id}/saude` ainda concentra consultas de schema (16) — pendência.

## 3. Assets

| Asset | Antes | Depois (WebP) |
| --- | ---: | ---: |
| `hero-clinic` | 588.885 B | 61.216 B (23.640 B na variante 768) |
| `pet-spa` | 650.993 B | 92.970 B |
| `store-editorial` | 594.392 B | 70.956 B |
| logo (navbar/rodapé) | 491.374 B | 4.212 B (WebP) / 31.562 B (PNG) |

Portal: removidos o script `cdn.tailwindcss.com` (~350 KB, estimativa) e o CSS Font Awesome do CDN; substituídos por `public/css/portal-tailwind.css` (`26.298 B`) e `public/vendor/fontawesome/css/all.min.css` (`75.736 B`) + `.woff2` locais.

## 4. Testes locais executados (pós-correções, SQLite + MySQL 8.0 Docker)

- **Regressão detectada e corrigida durante desenvolvimento (`1b943cb`):** memoizar `OnlineOrderConfigService::all()` na instância gerou falha em `OnlineOrdersEndToEndTest::test_delivery_option...` (HTTP 201 em vez de 422); corrigido removendo o cache por instância e mantendo apenas a memoização por requisição no container em `Setting`.
- **Reprodução e correção de compatibilidade MySQL 8.0 (`d2656c4`):** no CI Run `#21`, o step 9 do job MySQL 8.0 falhou com `SQLSTATE[HY000]: General error: 1553 Cannot drop index 'idx_sto_user_status_dates': needed in a foreign key constraint` durante `migrate:rollback --step=2`. Reproduzido localmente via Docker `mysql:8.0` em modo estrito (`vetessence-mysql8`) e corrigido com `ensureSupportingForeignKeyIndex()` no `down()` de `2026_12_17_150000_add_phase6_performance_indexes.php`; revalidado localmente com `migrate:fresh --force`, `migrate:rollback --step=2 --force` e `migrate --force` (todos exit `0`).
- **Build de produção:** `npm run production` (Mix) e `npm run build:portal` executados com sucesso; manifesto admin (`public/mix-manifest.json`) preservado intacto com `/js/appointments-calendar.js` e rebuild específico do Portal (`npm run build:portal`, exit `0`).
- **PHPUnit Fases 3, 4 e 5 (SQLite `:memory:`, PHP 8.4.27):** `OK (34 tests, 640 assertions)`, 0 falhas, 0 erros, 0 depreciações (`PublicSiteAndStoreTest.php`, `ExampleTest.php`, `PortalPhase4RedesignTest.php`, `Phase5PwaTest.php`).
- **PHPUnit Fase 1 consolidada (15 arquivos, SQLite `:memory:`, PHP 8.4.27):** `OK (91 tests, 953 assertions)`, 0 falhas, 0 erros, 0 depreciações.
- **Total PHPUnit executado localmente:** **125 testes, 1.593 asserções, 0 falhas, 0 erros**.
- **Node.js Service Worker (`node --test tests/Pwa/service-worker.test.mjs`):** **9/9 aprovados, 0 falhas** (inclui 1 teste novo para `/vendor/fontawesome/` e purge de caches `v1.1.0`).
- **Nota de execução local (PHPUnit em Windows):** sem `DB_DATABASE=':memory:'`, execuções simultâneas em arquivo `database/database.sqlite` disputam lock no Windows; a suíte completa foi executada sequencialmente com `DB_DATABASE=':memory:'` conforme `.github/workflows/phase1-ci.yml`.

## 5. CI (GitHub Actions)

- **Run `#21` (`https://github.com/osmair36/vetessence/actions/runs/50125576323`, SHA `61c5755`):** `Testes (PHP 8.4 + SQLite)` **aprovado**; `Testes (PHP 8.4 + MySQL 8.0 InnoDB)` **falhou** no step 9 (`Verify full migrations up/down compatibility on MySQL 8.0`).
- **Run `#22` (`https://github.com/osmair36/vetessence/actions/runs/50140843470`, SHA `d2656c41443678294f83da0eaa90c8a23e1007c0`):** **APROVADO nos dois jobs**:
  - `Testes (PHP 8.4 + SQLite)` (`https://github.com/osmair36/vetessence/actions/runs/50140843470/job/154612561214`): `success` (steps 1–13 aprovados: Fase 1 [15 arquivos], Fase 3, Fase 4, Fase 5 PHPUnit + Node SW).
  - `Testes (PHP 8.4 + MySQL 8.0 InnoDB)` (`https://github.com/osmair36/vetessence/actions/runs/50140843470/job/154612561933`): `success` (steps 1–13 aprovados: `migrate:fresh`, `migrate:rollback --step=2`, `migrate`, Fase 1 [15 arquivos], Fase 3, Fase 4, Fase 5 em MySQL 8.0 InnoDB Strict Mode).

## 6. Verificações visuais, responsivas e de acessibilidade

- **Verificação automatizada via Playwright `1.59.1` (Chrome headless local em `127.0.0.1:8196`, `serviceWorkers: 'block'`):**
  - Rotas verificadas nos viewports `390×844` (mobile) e `1280×800` (desktop): `/`, `/loja`, `/loja/carrinho`, `/instalar-app`, `/offline`, `/portal/login` (**12 verificações**).
  - Resultado observado: HTTP `200`, `overflowPx: 0` (sem estouro horizontal) em todas as 12 verificações; `missingAlt: []`, `h1Count: 1`, `hasMain: true`, `hasSkipLink: true`, `failedAssetsCount: 0`; `cdnCount: 0` em `/offline` e `1` (apenas Google Fonts) nas rotas online. Em `/` (`390×844`) após `scrollTo`, a imagem do rodapé com `loading="lazy"` (`logo-amigobicho-sm.png`) ainda concluía decodificação após a janela de 400 ms do script; no desktop `/` todas as 5 imagens reportaram carregamento completo.
  - Navegação por teclado verificada: primeira tecla `Tab` em `/` foca `<a href="#conteudo-principal">Pular para o conteúdo principal</a>`; `Tab` em `/portal/login` exibe contorno `2px solid`.
  - **Observação técnica registrada (sem alterar regras da Fase 5):** sem `serviceWorkers: 'block'`, na primeira visita sem controlador prévio, `clients.claim()` em `public/sw.js` dispara `controllerchange` em `public/js/pwa.js:354-358`, ocasionando recarregamento único na primeira carga (`Execution context was destroyed` em navegação subsequente imediata). Fica registrado como melhoria candidata para etapa de homologação PWA.
- **Não executados (pendências de homologação):** auditoria automatizada axe-core / Lighthouse, métricas reais de Core Web Vitals (`LCP`, `INP`, `CLS` em HTTPS/4G), testes manuais com leitores de tela (NVDA, JAWS, VoiceOver, TalkBack), zoom `200%`/`400%` manual, fluxo autenticado completo em browser com dados reais, e `EXPLAIN` em MySQL com volume de produção. **Conformidade total WCAG 2.2 AA e metas de CWV em campo não são declaradas.**
