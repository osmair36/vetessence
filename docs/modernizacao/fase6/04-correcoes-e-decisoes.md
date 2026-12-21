# Fase 6 — Correções Implementadas e Decisões Técnicas

**Branch:** `feature/phase6-performance-accessibility` · **Base:** `0d2bab4`

## 1. Commits

| SHA | Escopo |
| --- | --- |
| `ef6454e` | Documentos 01–03 (diagnóstico, plano, auditoria WCAG) |
| `5021758` | Frontend: Tailwind/Font Awesome locais no Portal, imagens WebP, `<picture>`, `width/height`, `fetchpriority`, Service Worker `v1.2.0` |
| `3faeafa` | Backend: `Setting` memoizado por requisição, `SchemaCache`, N+1, consultas em lote de disponibilidade, migration de índices |
| `1b943cb` | Correção de regressão: remoção do cache por instância em `OnlineOrderConfigService` |
| `c0780a0` | Acessibilidade WCAG 2.2 AA (CSS, views, `pwa.js`) |
| `61c5755` | Documentos 04–05 e inclusão de `feature/phase6-performance-accessibility` no gatilho `push` do CI |
| `d2656c4` | Correção MySQL 8.0 InnoDB na migration `2026_12_17_150000`: garante índice de suporte para FK antes de `dropIndex()` em `down()` (`ensureSupportingForeignKeyIndex`) |

## 2. Decisões e justificativas

- **CDNs do Portal substituídos** por `public/css/portal-tailwind.css` (compilado, minificado) e `public/vendor/fontawesome/`. Bundles do admin (`app.css`, `app.js`, `mix-manifest.json`) mantidos intactos; a compilação do Portal roda por `npm run build:portal` (parte de `npm run production`).
- **Fontes do Google mantidas** (`preconnect` + `display=swap`, fallback nativo). Auto-hospedagem fica como pendência.
- **Admin (AdminLTE e CDNs)** fora do escopo — risco de regressão operacional.
- **Imagens originais preservadas** como fallback do `<picture>`.
- **Service Worker `v1.2.0`:** política da Fase 5 inalterada (nenhum HTML em cache; só estáticos públicos e `/offline`). Adicionado o prefixo `/vendor/fontawesome/`. Caches `v1.1.0` são expurgados no `activate`. Testes Node e PHPUnit atualizados e ampliados (+1 teste Node).
- **`Setting::get`** usa mapa por requisição no container, invalidado em `set`/`setEncrypted`/eventos do model. Sem cache entre requisições, evitando configuração desatualizada.
- **`SchemaCache`** memoiza `hasTable/hasColumn` no container (escopo de requisição/teste).
- **`expireStaleOrders($notifier, true)`** (limite de 15 s via `Cache::add`) só em leituras GET da loja/carrinho; checkout, reservas e agendador permanecem sem limite. Desativado em testes.
- **Migration de índices** (`2026_12_17_150000`): aditiva, idempotente, reversível, ignora tabelas/colunas ausentes. Índices baseados nos filtros reais das consultas auditadas; **não há `EXPLAIN` em MySQL com volume real**, portanto o ganho em produção não foi medido.
- **Regressão encontrada e revertida (parcialmente):** memoizar `OnlineOrderConfigService::all()` na instância deixou a configuração desatualizada entre instâncias do serviço (teste de entrega desabilitada retornou 201 em vez de 422). Removido; a memoização por requisição em `Setting` permanece.
- **`whereDate` → `where`** em colunas `DATE` somente onde seguro; em `PortalAppointmentService::hasOverlap` mantido `whereDate` no SQLite (armazenamento com hora) e comparação direta nos demais drivers.
- **Segurança/privacidade/pagamentos/OTP/estoque/agendamento:** nenhuma regra alterada.

## 3. Acessibilidade — o que foi feito

Contraste de bordas de controles (`--ab-control-border #8F8575`), placeholders, `text-gray-400`, badge do eco-banner; foco visível em fundos escuros e com `forced-colors`; `scroll-padding`; `prefers-reduced-motion` com `fa-spin`; `<main tabindex="-1">`; hierarquia de títulos (rodapé, `empty-state` com `headingTag`, login); rótulos/`id` órfãos (pets/edit, filtros de pet, PIX); `aria-expanded/aria-controls/Escape` em reagendar/cancelar; `fieldset/legend` e `aria-live` na escolha de horário; QR PIX com `alt` descritivo e `alert()` substituído por regiões `role="status"/"alert"`; `aria-current` (chips, breadcrumb `<ol>`, pílula do usuário); `alt=""` em logos redundantes; remoção de `maximum-scale=1`; `pwa.js` sem live regions aninhadas, ribbon após o skip link, Escape fecha avisos; `verify-prescription` com landmarks, skip link, formulário manual e foco; alvos de toque ≥ 44 px nas telas principais.

## 4. Não implementado nesta rodada (documentado como pendência)

`aria-invalid`/`aria-describedby` em todos os formulários; `autocomplete` em `portal/account/show` e carrinho; `aria-hidden` nos ícones FA restantes em subpáginas legadas; `min-h` < 44 px remanescente em algumas views (dashboard, documents, exams, notifications, vaccinations, cart); botão verde `bg-green-600` já substituído em `invoices/show`, outros `green-600` não auditados; `<fieldset>` em `notifications/preferences`; paginação de listas extensas (faturas, prontuários, exames); verificação em leitor de tela.
