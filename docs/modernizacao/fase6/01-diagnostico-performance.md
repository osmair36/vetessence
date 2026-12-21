# Fase 6 — Diagnóstico de Performance (Linha de Base)

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/phase6-performance-accessibility`  
**SHA-base:** `0d2bab4fde82c789fada606174103353e1c92c89` (`feature/phase5-pwa`, CI Run `#20` aprovado)  
**Data do diagnóstico:** `2026-12-17`  
**Ambiente de medição:** Windows 11, PHP 8.4.27, Node.js v20.19.5, SQLite `:memory:` (17 rotas principais com massa controlada: 1 filial, 1 veterinário, 1 tutor, 3 pets, 3 prontuários, 3 agendamentos, 12 produtos online, 6 serviços online, 1 pedido online, 4 notificações).

> **Transparência metodológica:** As contagens de queries SQL, tamanhos de payload de assets e dimensões de imagem abaixo são **medições reais** coletadas antes de qualquer modificação de código. Valores de Core Web Vitals em campo (`LCP`, `INP`, `CLS` em 4G/dispositivos móveis reais) dependem de ambiente de homologação HTTPS com tráfego real e são marcados explicitamente como estimativas técnicas / pendências de homologação.

---

## 1. Linha de Base — Consultas SQL e Payload HTML por Rota (Antes das Otimizações)

| Rota | HTTP | Queries Totais | Queries Duplicadas | Queries de Schema (`pragma`/`information_schema`) | HTML (bytes) | Tailwind Play CDN | Font Awesome CDN |
| --- | ---: | ---: | ---: | ---: | ---: | :---: | :---: |
| `GET /` (Site Institucional) | 200 | **25** | 17 | 0 | 39.558 | Não | Não |
| `GET /loja` (Loja Pública) | 200 | **26** | 15 | 2 | 55.399 | Não | Não |
| `GET /loja/produto/{id}` (Detalhe Produto) | 200 | **26** | 15 | 2 | 15.614 | Não | Não |
| `GET /loja/carrinho` (Carrinho Visitante) | 200 | **22** | 15 | 2 | 9.699 | Não | Não |
| `GET /offline` (PWA Offline) | 200 | **2** | 0 | 0 | 8.217 | Não | Não |
| `GET /instalar-app` (PWA Instalar) | 200 | **6** | 5 | 0 | 14.340 | Não | Não |
| `GET /portal/login` (Login OTP) | 200 | **11** | 10 | 0 | 17.787 | **SIM** | **SIM** |
| `GET /portal/dashboard` (Dashboard Tutor) | 200 | **34** | 12 | 6 | 27.207 | **SIM** | **SIM** |
| `GET /portal/pets` (Meus Pets) | 200 | **15** | 8 | 2 | 22.187 | **SIM** | **SIM** |
| `GET /portal/pets/{id}` (Ficha do Pet) | 200 | **23** | 9 | 2 | 16.634 | **SIM** | **SIM** |
| `GET /portal/pets/{id}/saude` (Saúde Pet) | 200 | **39** | 11 | 14 | 19.159 | **SIM** | **SIM** |
| `GET /portal/appointments` (Consultas) | 200 | **19** | 8 | 2 | 18.257 | **SIM** | **SIM** |
| `GET /portal/documentos` (Documentos) | 200 | **27** | 10 | 10 | 12.955 | **SIM** | **SIM** |
| `GET /portal/exams` (Exames) | 200 | **19** | 8 | 5 | 12.347 | **SIM** | **SIM** |
| `GET /portal/loja` (Loja do Portal) | 200 | **31** | 13 | 4 | 51.170 | **SIM** | **SIM** |
| `GET /portal/pedidos` (Pedidos) | 200 | **22** | 8 | 4 | 12.966 | **SIM** | **SIM** |
| `GET /portal/notificacoes` (Notificações) | 200 | **18** | 10 | 3 | 21.394 | **SIM** | **SIM** |
| **Total (17 rotas)** | — | **365** | **174** | **56** | — | **11/11 Portal** | **11/11 Portal** |

---

## 2. Linha de Base — Assets Estáticos, Imagens e Dependências Externas

### 2.1 Inventário real de assets públicos (`public/`)
| Asset | Tamanho Atual | Dimensões / Tipo | Impacto Estimado (LCP/CLS/Transferência) |
| --- | ---: | --- | --- |
| `public/img/editorial/hero-clinic.jpg` | **588.885 B** (575 KB) | `1344×756` JPEG | **Alto (LCP da Home)** — sem WebP, sem `width`/`height`, sem `fetchpriority="high"` |
| `public/img/editorial/pet-spa.jpg` | **650.993 B** (636 KB) | `1152×864` JPEG | **Alto** — abaixo da dobra, sem WebP, sem `loading="lazy"`, sem `width`/`height` |
| `public/img/editorial/store-editorial.jpg` | **594.392 B** (580 KB) | `1152×864` JPEG | **Alto (LCP da Loja)** — sem WebP, sem `width`/`height`, sem `loading="lazy"` na Home |
| `public/img/logo-amigobicho.png` | **491.374 B** (480 KB) | `638×602` PNG | **Alto** — renderizado em `40×40`/`42×42` na navbar/footer de todas as páginas |
| `public/css/amigobicho-design-system.css` | 16.604 B | CSS local | Adequado |
| `public/css/portal.css` | 20.208 B | CSS local | Adequado |
| `public/css/pwa.css` | 3.696 B | CSS local | Adequado |
| `public/js/pwa.js` | 15.642 B | JS local (`defer`) | Adequado |
| **Subtotal imagens editoriais + logo** | **2.325.644 B (~2,22 MB)** | — | **Gargalo crítico em 3G/4G e no precache do SW `v1.1.0`** |

### 2.2 Dependências externas identificadas no Site e Portal
1. **Tailwind Play CDN (`https://cdn.tailwindcss.com`)** em `resources/views/portal/layouts/app.blade.php:19`:
   - Carrega script JavaScript de ~350 KB no `<head>` (render-blocking) para compilar classes Tailwind em tempo de execução no navegador (prejudica `FCP`, `LCP`, `INP` e causa FOUC).
   - Impede uso offline consistente dos estilos do Portal caso a rede oscile, apesar de `tailwindcss ^3.1.0` (v3.4.19 em `package-lock.json`) já existir no repositório.
2. **Font Awesome CDN (`https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css`)** em `resources/views/portal/layouts/app.blade.php:20`:
   - Dependência externa render-blocking no `<head>`, apesar de `@fortawesome/fontawesome-free ^7.2.0` já constar em `package.json` / `package-lock.json`.
3. **Google Fonts (`Fraunces` e `Plus Jakarta Sans`)** em `layouts/public.blade.php:15-17` e `portal/layouts/app.blade.php:15-17`:
   - Já utiliza `preconnect` e `display=swap` (fallback imediato para `Georgia` / system sans-serif). Mantido como dependência opcional com degradação graciosa (sem bloqueio de renderização de texto); avaliado em `02-plano-de-otimizacao.md`.
4. **Área Administrativa (`layouts/adminlte.blade.php`, `layouts/auth.blade.php`, `layouts/mobile.blade.php`):**
   - Mantém CDNs legados (AdminLTE 3.2, DataTables, TinyMCE, jQuery, Bootstrap 4.6) fora do escopo de reescrita desta fase para evitar regressão operacional nos módulos administrativos existentes; documentado como pendência futura de modernização.

---

## 3. Gargalos de Backend, N+1 e Banco de Dados Identificados

| # | Gargalo | Arquivos Envolvidos | Impacto | Risco | Esforço |
| --- | --- | --- | :---: | :---: | :---: |
| B1 | **`Setting::get()` sem memoização** — dispara 1 `SELECT` por chamada (5–17 queries duplicadas por página; 24–36 em `OnlineOrderConfigService::all()`) | `app/Models/Setting.php:19`, `app/Services/OnlineOrders/OnlineOrderConfigService.php:12`, `app/helpers.php` | **Alto** | Baixo | Baixo |
| B2 | **`Schema::hasTable()` / `Schema::hasColumn()` em hot path** — dispara 2–14 queries de metadados por requisição (Dashboard: 6; Pet Health: 14; Documents: 10) | `DashboardController.php`, `portal/layouts/app.blade.php:40`, `PortalHealthService.php`, `PortalNotificationService.php`, `VetAvailabilityService.php`, `OnlineReservationService.php` | **Alto** | Baixo | Baixo |
| B3 | **N+1 em `ServicePriceTier::getPrice()`** mesmo com `priceTiers` já eager-loaded (1–2 queries por serviço em catálogo/carrinho) | `OnlineCatalogService.php:171`, `ServicePriceTier.php:22`, `PortalCartService.php:243` | **Alto** | Baixo | Baixo |
| B4 | **N+1 em `Prescription::is_controlled` / `type_label`** (2N queries em `prescriptions/index`, 1N em timeline/documentos) | `Prescription.php:109`, `PortalHealthService.php:316` | **Alto** | Baixo | Baixo |
| B5 | **N+1 severo em disponibilidade veterinária (`vetDates` e `availableVets`)** — até 5 queries × 60 dias (~250–300 queries/AJAX) e dupla chamada em `availableVets` | `VetAvailabilityController.php:36,102`, `VetAvailabilityService.php:16,29` | **Alto** | Médio | Médio |
| B6 | **N+1 de estoque reservado (`getAvailableStock`) e `expireStaleOrders()` repetido** em carrinho, merge e checkout | `GuestCartService.php:172,362`, `PortalCartService.php:195`, `OnlineOrderService.php:103` | **Médio** | Baixo | Baixo |
| B7 | **Carregamento duplicado / over-fetching de catálogo** na Home (`take(4)` após carregar tudo) e na Loja Pública (carrega catálogo 2× ao filtrar) | `PublicSiteController.php:41`, `PublicStoreController.php:41,102` | **Alto** | Baixo | Baixo |
| B8 | **`whereDate()` em colunas SQL `DATE`** impedindo uso de índices B-tree no MySQL | `DashboardController.php:34`, `OnlineCatalogService.php:30`, `VetAvailabilityService.php`, `PortalAppointmentService.php` | **Alto** | Baixo | Baixo |
| B9 | **Bug de eager-load `limit(1)` global em `weightRecords`** no Dashboard + carregamento ilimitado de `weightRecords` em `PetController` + 3 queries redundantes em `PetPolicy` | `DashboardController.php:22`, `PetController.php:28,67,168`, `PetPolicy.php:20` | **Médio** | Baixo | Baixo |
| B10 | **Escritas em rotas GET / polling:** `expireStaleOrders()` em toda leitura da loja/pedidos e `UPDATE last_used_at` em toda requisição autenticada no Portal | `OnlineReservationService.php:312`, `RestoreTutorPortalSession.php:53` | **Alto** | Baixo | Baixo |
| B11 | **Consultas duplicadas de layout/dashboard/faturas:** contagem de notificações e carrinho reexecutadas em `portal/layouts/app.blade.php`; 4 `PaymentGateway::exists()` em `InvoiceController::show`; 2 queries de faturas pendentes + vacinações históricas sem filtro SQL no Dashboard | `DashboardController.php`, `portal/layouts/app.blade.php:39`, `InvoiceController.php:30` | **Médio** | Baixo | Baixo |
| B12 | **Índices compostos ausentes** em tabelas quentes (`products`, `services`, `appointments`, `pets.microchip_number`, `pet_tutor`, `medical_records`, `prescriptions`, `exams`, `pet_exam_results`, `health_certificates`, `vaccinations`, `online_orders`, `online_stock_reservations`, `online_slot_reservations`, `tutor_notifications`, `invoices`, `weight_records`, `staff_time_off`) | `database/migrations/` | **Alto** | Baixo | Baixo |
| B13 | **Consultas sem paginação** em faturas, prontuários, exames e catálogos extensos | `InvoiceController.php:17`, `MedicalRecordController.php:30`, `ExamController.php:40` | **Médio** | Baixo | Baixo |

---

## 4. Core Web Vitals — Avaliação Estrutural (Estimativa de Linha de Base)

- **LCP (Largest Contentful Paint):** Comprometido na Home por `hero-clinic.jpg` (575 KB sem WebP e sem `fetchpriority="high"`/`preload`), na Loja por `store-editorial.jpg` (580 KB) e no Portal pelo `<script src="https://cdn.tailwindcss.com">` render-blocking + Font Awesome CDN.
- **CLS (Cumulative Layout Shift):** Risco elevado em imagens sem `width`/`height` explícitos (`hero-clinic.jpg`, `pet-spa.jpg`, `store-editorial.jpg`, logos, fotos de pets e QR codes PIX) e pelo FOUC do Tailwind Play CDN no Portal.
- **INP (Interaction to Next Paint):** Penalizado no Portal pela execução síncrona do compilador JIT do Tailwind Play CDN no main thread e por AJAX lento em `vetDates` (até 300 queries SQL).

> **Limitação de medição:** Métricas reais de campo (CrUX / Lighthouse em HTTPS móvel real) não existem neste ambiente local sem HTTPS público e deverão ser confirmadas na homologação operacional.
