# Fase 6 — Plano de Otimização (Performance, Assets, Banco e PWA)

**Branch:** `feature/phase6-performance-accessibility`  
**SHA-base:** `0d2bab4fde82c789fada606174103353e1c92c89`

---

## 1. Princípios de Execução

1. **Preservação integral das regras de negócio e segurança:** zero alterações na autenticação OTP, sessão absoluta de 30 dias, privacidade clínica (`shared_with_tutor NOT NULL DEFAULT false`), travas de estoque/agenda, idempotência de pagamentos/webhooks ou política de cache da Fase 5.
2. **Cache compatível com a Fase 5:** nenhuma página HTML dependente de sessão, autenticação, CSRF ou carrinho entra no Service Worker ou em cache HTTP compartilhado; somente recursos estáticos públicos (CSS, JS, WebP, fontes locais de ícones, manifesto e `/offline` estático).
3. **Commits pequenos, objetivos e reversíveis:** separação clara entre diagnóstico, otimização de frontend/assets, otimização de backend/banco, correções WCAG 2.2 AA, testes/CI e encerramento documental.

---

## 2. Frente 1 — Frontend, Build Local e Imagens (Prioridade Alta)

### 2.1 Substituição de CDNs no Portal do Tutor (Build de Produção Local)
- **Tailwind Play CDN → CSS compilado localmente (`public/css/portal-tailwind.css`):**
  - Criar `tailwind.portal.config.js` e `resources/css/portal-tailwind.css` escaneando `resources/views/portal/**/*.blade.php`, `resources/views/components/portal/**/*.blade.php`, `resources/views/public/**/*.blade.php` e `resources/views/layouts/public.blade.php`.
  - Integrar no `webpack.mix.js` para gerar `public/css/portal-tailwind.css` minificado via `npm run production` (preservando intactos `public/css/app.css` e `public/js/app.js` do sistema administrativo).
  - Remover `<script src="https://cdn.tailwindcss.com"></script>` de `resources/views/portal/layouts/app.blade.php`.
- **Font Awesome CDN → Hospedagem local (`public/vendor/fontawesome/`):**
  - Copiar `css/all.min.css` e `webfonts/` de `node_modules/@fortawesome/fontawesome-free` (já bloqueado em `package-lock.json`) para `public/vendor/fontawesome/` via `webpack.mix.js`.
  - Substituir `<link href="https://cdnjs.cloudflare.com/.../font-awesome/6.5.0/css/all.min.css">` em `resources/views/portal/layouts/app.blade.php` por `{{ asset('vendor/fontawesome/css/all.min.css') }}`.
- **Google Fonts (`Fraunces` & `Plus Jakarta Sans`):**
  - Mantidos com `preconnect` e `display=swap` + fallbacks nativos (`Georgia`, `-apple-system`, `Segoe UI`), evitando bloqueio de renderização de texto e preservando a tipografia variável optical-size da Fase 2 sem inflar o repositório com binários de fontes sem necessidade comprovada; registrado como item opcional de auto-hospedagem futura.

### 2.2 Otimização de Imagens, Dimensões Explícitas e Lazy Loading
- Gerar versões **WebP** otimizadas (via GD nativo do PHP 8.4) preservando os arquivos `.jpg`/`.png` originais como fallback de compatibilidade:
  - `public/img/editorial/hero-clinic.webp` (`1344×756`, qualidade 82) + `hero-clinic-768.webp` (`768×432` para viewports móveis).
  - `public/img/editorial/pet-spa.webp` (`1152×864`, qualidade 82).
  - `public/img/editorial/store-editorial.webp` (`1152×864`, qualidade 82).
  - `public/img/logo-amigobicho-sm.webp` e `public/img/logo-amigobicho-sm.png` (`128×120`, @3x retina para o emblema de `40–42px` na navbar/footer).
- Aplicar `<picture>` com `<source type="image/webp">` e atributos explícitos `width`, `height`, `decoding="async"`, `fetchpriority="high"` (nas imagens LCP acima da dobra) e `loading="lazy"` (em imagens abaixo da dobra e miniaturas).
- Adicionar `<link rel="preload" as="image" type="image/webp" ...>` para o hero LCP em `resources/views/public/home.blade.php`.

### 2.3 Atualização do Service Worker (`public/sw.js` `v1.2.0`)
- Atualizar `PWA_VERSION` para `v1.2.0` (expurgando automaticamente caches `v1.1.0` antigos no evento `activate`).
- Incluir `/vendor/fontawesome/` em `STATIC_ASSET_PREFIXES` (exclusivamente recursos estáticos públicos: CSS e WOFF2) e incluir `/css/portal-tailwind.css`, `/vendor/fontawesome/css/all.min.css`, `/img/logo-amigobicho-sm.webp` e os WebPs editoriais em `STATIC_PRECACHE_URLS` (substituindo os JPEGs/PNGs pesados de ~2,2 MB do precache inicial).
- Manter integralmente bloqueados: qualquer `text/html`, `no-store`, `private`, `no-cache`, `Set-Cookie`, `attachment`, mutações HTTP e origens externas.

---

## 3. Frente 2 — Backend, Consultas SQL e Banco de Dados (Prioridade Alta)

1. **Memoização segura de configurações (`Setting::get` + `OnlineOrderConfigService::all`):**
   - Carregar o mapa de configurações em 1 única query por requisição no container da aplicação (`app()->instance(...)`), com invalidação imediata em `Setting::set()`, `Setting::setEncrypted()` e eventos Eloquent `saved`/`deleted`.
   - Memoizar `OnlineOrderConfigService::all()` na instância do serviço, invalidando em `save()`.
2. **Cache de metadados de schema (`App\Support\SchemaCache`):**
   - Evitar consultas repetidas de `Schema::hasTable()` / `Schema::hasColumn()` em rotas quentes (escopado no container da requisição, sem vazamento entre testes).
3. **Eliminação de N+1:**
   - `OnlineCatalogService::resolveServicePricing()` usa `priceTiers` já carregados em memória antes de consultar o banco.
   - `OnlineCatalogService::getReservedQuantitiesByProductIds()` agrega reservas em 1 query `GROUP BY` para `GuestCartService`, `PortalCartService` e `OnlineOrderService`.
   - `GuestCartService::mergeIntoTutorCart()` reutiliza produtos pré-carregados e evita reexecutar `expireStaleOrders()` por item dentro da transação.
   - `Prescription::getIsControlledAttribute()` respeita `withExists('controlledSubstanceLogs')` carregado por `PortalHealthService::publishedPrescriptionsForPets()`.
   - `Pet::latestWeightRecord()` (`HasOne::latestOfMany`) corrige o eager-load `limit(1)` global no Dashboard e evita carregamento ilimitado de `weightRecords`.
   - `PetPolicy` reutiliza a relação `tutors` já carregada antes de consultar `pet_tutor`.
   - `VetAvailabilityService` adiciona consulta em lote (`getAvailableDatesForVet` e `getAvailableVets` com `$minLeadMinutes`) eliminando centenas de queries no AJAX `vetDates` e a dupla consulta em `availableVets`.
4. **Otimização de rotas quentes e redução de escrita em GET:**
   - `OnlineCatalogService::getAvailableCategories()` + `?int $limit` / `?int $excludeId` eliminam carregamento completo do catálogo na Home e dupla carga na Loja Pública.
   - `DashboardController`: consolida contagem/soma de faturas pendentes em 1 query, filtra vacinas próximas/vencidas no SQL e compartilha `$unreadNotificationsCount` / `$cartItemsCount` com `portal/layouts/app.blade.php`.
   - `Portal\InvoiceController::show()`: consolida 4 `PaymentGateway::exists()` em 1 consulta e faz eager-load de `pet`.
   - `RestoreTutorPortalSession`: atualiza `last_used_at` no máximo a cada 5 minutos e compartilha a sessão resolvida em `$request->attributes` para `AccountController`.
   - `OnlineReservationService::expireStaleOrders()`: aceita modo `throttled` (cooldown de 15s via `Cache::add`, desativado em testes e nunca usado em checkout/reservas/Artisan) para rotas GET/polling.
   - Trocar `whereDate()` por `where()` em colunas SQL `DATE` para permitir uso de índices B-tree no MySQL.
5. **Migration aditiva e reversível de índices compostos (`2026_12_17_150000_add_phase6_performance_indexes.php`):**
   - Índices validados em SQLite e MySQL 8.0 InnoDB Strict Mode, com `up()` idempotente e `down()` reversível.

---

## 4. Frente 3 — Acessibilidade WCAG 2.2 AA (Prioridade Alta)

Executar todas as correções Críticas, Sérias e Moderadas mapeadas em `03-auditoria-acessibilidade.md` preservando a identidade visual da Fase 2:
- Contraste de texto (>= 4,5:1) e componentes de UI/bordas (>= 3:1 via `--ab-control-border: #8F8575`).
- Foco visível em fundos claros, escuros e Windows High Contrast (`forced-colors`), além de `scroll-padding` (WCAG 2.4.11).
- Landmarks, `<main tabindex="-1">`, hierarquia de cabeçalhos sem saltos nem `<h1>` duplicado.
- Rótulos completos (`<label for>`, `aria-invalid`, `aria-describedby`, `autocomplete`), `<fieldset><legend>` em grupos de checkboxes/horários.
- ARIA de disclosure/estado (`aria-expanded`, `aria-controls`, `aria-pressed`, `aria-current`, `Escape` e gerenciamento de foco), correção de live regions aninhadas e ordem de tabulação do banner offline no `pwa.js`.
- Alvos de toque mínimos >= `44×44px`, remoção de `maximum-scale=1` em `layouts/online-store.blade.php`, e modernização acessível de `verify-prescription.blade.php`.
- `prefers-reduced-motion: reduce` cobrindo spinners infinitos (`.fa-spin`).
