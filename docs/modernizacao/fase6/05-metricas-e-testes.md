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

Portal: removidos o script `cdn.tailwindcss.com` (~350 KB, estimativa) e o CSS Font Awesome do CDN; substituídos por `portal-tailwind.css` (~27 KB) e Font Awesome local.

## 4. Testes locais (SQLite)

- Teste de regressão encontrado: `OnlineOrdersEndToEndTest::test_delivery_option...` falhou (201≠422) após memoização por instância; corrigido em `1b943cb`; `OnlineOrdersEndToEndTest`, `PortalStoreOrdersTest` e `PublicSiteAndStoreTest` → `OK (30 tests, 355 assertions)`.
- Fase 1 (15 arquivos) executada **antes** da correção: 91 testes, 1 falha (a acima). **Reexecução completa da Fase 1 após a correção e o commit de acessibilidade ocorre no CI** (ver 05 abaixo).
- Fases 3, 4, 5 (PHPUnit): OK — 21/208, 4/172, 9/260.
- Node SW: 9/9 aprovados.
- Build de produção: `npm run production` (Mix) compilou com sucesso; `npm run build:portal` OK.

## 5. CI (GitHub Actions)

Preenchido após a execução — ver `06-encerramento.md`.

## 6. Acessibilidade automatizada / manual

**Não executados:** axe/Lighthouse automatizado, teste com NVDA/JAWS/VoiceOver/TalkBack, teclado em dispositivo real, zoom 200%/400%. As correções acima vêm de inspeção estática e cálculo de contraste. **Conformidade WCAG 2.2 AA não é declarada.**
