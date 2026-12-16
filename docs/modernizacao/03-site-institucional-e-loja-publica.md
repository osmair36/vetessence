# Fase 3 — Site Institucional e Loja Virtual Pública Integrada (Consolidado — Rodada Final de Correções)

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch da Fase 3 (preservada):** `feature/phase3-site-and-public-store` (`28ed8772401228c0e05018636dbf2f29689ae2ad`)  
**Status da Fase 2 (Identidade Visual):** `APROVADO PELO RESPONSÁVEL DO PROJETO` (2026-12-16)  
**Status da Fase 3 (Site Institucional e Loja Pública):** `APROVADO PELO RESPONSÁVEL DO PROJETO` (2026-12-16)  
**Decisão Operacional — Contato Público:** manter exclusivamente os canais oficiais de contato da clínica (sem formulário fictício ou pré-agendamento público para visitantes não autenticados nesta etapa; agendamentos continuam pelos fluxos autorizados existentes).  
**Autorização para Produção:** `NÃO AUTORIZADA` *(aprovação funcional/visual e validação automatizada não equivalem a autorização de deploy ou merge na `main`)*

---

## 1. Resumo da Entrega

A **Fase 3** implementa a raiz pública (`/`) e a vitrine comercial (`/loja`) do Amigo Bicho utilizando a direção visual documentada na Fase 2 como **referência de trabalho** (`Fraunces` + `Plus Jakarta Sans`, paleta botânica com conformidade WCAG 2.1 AA), alimentada **100% por dados reais do banco** e reutilizando integralmente o backend existente (`OnlineCatalogService`, `PortalCartService`, `OnlineOrderService`, `TutorOtpService`, `TutorSessionService`).

Nas rodadas corretivas autorizadas, foram implementadas e validadas as seguintes garantias:
1. **Mesclagem transacional e idempotente do carrinho de visitante (`GuestCartService::mergeIntoTutorCart` + `guest_cart_merge_claims`)**:
   - Transação atômica externa (`DB::transaction`) com savepoints por item (`DB::transaction` aninhada) e tabela aditiva reversível `guest_cart_merge_claims` (`UNIQUE(tutor_id, idempotency_key)`).
   - Em caso de **falha inesperada** (`\Throwable`) após um primeiro item ter sido processado, a transação externa sofre **rollback atômico completo**, mantendo a sessão visitante intacta e evitando duplicação em retentativas.
   - Em caso de **requisição repetida/concorrente ou falha de persistência da sessão HTTP pós-commit**, a restrição `UNIQUE(tutor_id, idempotency_key)` bloqueia qualquer duplicação em `portal_cart_items` e limpa o resíduo da sessão.
   - Em caso de **rejeição por validação de negócio** (indisponibilidade, expiração, estoque insuficiente ou preço inválido), apenas o savepoint do item sofre rollback e o item permanece preservado na sessão visitante com motivo claro.
   - Feedback explícito ao tutor para transferências **concluídas**, **parciais** ou **interrompidas**.
2. **Preservação segura do destino de agendamento (`PortalRedirectSanitizer` + `OtpLoginController` + views públicas)**: CTAs públicos (`Agendar Consulta`, carteira de vacinação, resultados de exames, serviços online) preservam o destino legítimo durante o fluxo OTP WhatsApp; validação rigorosa bloqueia open redirects externos, protocol-relative (`//evil`), path traversal, rotas inexistentes e rotas administrativas (`/dashboard`, `/users`, `/portal/logout`).
3. **Coerência e transparência em Contato e Pré-Agendamento (`#contato`)**: ausência de formulário fictício ou mensagem simulada; preservação do layout editorial em 2 colunas separando o fluxo real de tutores cadastrados dos canais oficiais para visitantes e formalizando a decisão operacional pendente.
4. **Acessibilidade e Design System (WCAG 2.1 AA)**: contraste terracota corrigido (`--ab-terracotta-600: #9D4F30` **`5.84:1` AA**, hover `--ab-terracotta-800: #7A3D24` **`8.33:1` AAA**), alvos de toque `min-height: 44px` em `.ab-btn-sm`, `.ab-chip` e input do carrinho, estados `:focus-visible`, `:active`, `:disabled`, skip link e atributos ARIA.
5. **Testes automatizados e CI real no GitHub Actions (SQLite)**: ampliação para **20 testes** em `PublicSiteAndStoreTest.php` (+ `ExampleTest.php` = **21 testes**) somados aos **15 arquivos / 90 testes / 939 asserções** da Fase 1 em `.github/workflows/phase1-ci.yml` (exclusivamente SQLite nesta rodada; validação em MySQL/MariaDB permanece pendente fora deste escopo).

---

## 2. Detalhamento Técnico das Correções

### 2.1 Carrinho de Visitante — Fronteira Transacional DB ↔ Sessão HTTP (`app/Services/Public/GuestCartService.php`)
- **Migration aditiva reversível:** `database/migrations/2026_12_16_120000_create_guest_cart_merge_claims_table.php` (`UNIQUE(tutor_id, idempotency_key)`).
- **`addProduct()` / `updateQuantity()`**: atribuem `seen_unit_price` (calculado no servidor) e um UUID `merge_id` único para cada adição/alteração intencional.
- **`PortalCartService::addProduct()`**: aplica `lockForUpdate()` na consulta do `PortalCartItem` existente quando executado dentro de transação ativa, serializando atualizações concorrentes em bancos transacionais (InnoDB/MySQL) sem alterar regras comerciais.
- **`mergeIntoTutorCart(Request $request, Tutor $tutor)`**:
  - Executa `$this->reservations->expireStaleOrders($this->notifier)` antes da transferência.
  - Envolve o lote em `DB::transaction(...)` externa com savepoint (`DB::transaction(...)` aninhada) por item:
    - Grava o claim `(tutor_id, idempotency_key)` em `guest_cart_merge_claims` na mesma transação que chama `PortalCartService::addProduct()`.
    - **`ValidationException`:** o savepoint desfaz apenas o claim daquele item; o item permanece em `$remaining` e é reportado em `rejected_items` com o motivo do servidor.
    - **`QueryException` de violação UNIQUE com claim existente:** indica item já transferido anteriormente (retentativa após perda de flush de sessão HTTP ou requisição concorrente); não chama `addProduct()`, evita duplicação e remove o item residual da sessão (`already_merged`).
    - **Qualquer outra exceção inesperada (`\Throwable`):** escapa da transação externa, disparando **rollback atômico completo** de todos os itens e claims daquela tentativa, registra log `guest_cart_merge_interrupted`, preserva integralmente `$raw` na sessão visitante e retorna `status: 'interrupted'` com `interrupted: true` e `interrupted_reason`.
- **`formatMergeFeedback(array $mergeResult)`**: retorna mensagens claras de status/erro para transferência **concluída**, **parcial** (com motivos item a item), **preço atualizado pelo servidor** ou **interrompida**.

### 2.2 Preservação do Destino de Agendamento e Proteção Anti-Open-Redirect
- **Novo serviço dedicado:** `app/Services/Portal/PortalRedirectSanitizer.php`
  - Valida tanto caminhos relativos (`/portal/...`) quanto URLs completas da mesma origem (`$request->getHost()` e porta).
  - Bloqueia caracteres de controle (`\r`, `\n`, `\0`), barras invertidas `\`, credenciais `user@host`, URLs protocol-relative (`//evil.example`), esquemas inválidos (`javascript:`, `data:`), path traversal (`..`), rotas inexistentes, rotas administrativas (`/dashboard`, `/users`) e rotas de autenticação (`/portal/login`, `/portal/logout`).
  - Confirma via `Route::getRoutes()->match()` que o destino corresponde a uma rota GET real com prefixo `portal.` protegida pelo middleware `auth:tutor`, retornando sempre caminho relativo normalizado.
- **`OtpLoginController::create()` e `verify()`**: sanitizam qualquer parâmetro `destino`/`intended` na entrada e também o valor `url.intended` na sessão antes do redirecionamento final pós-OTP (defesa em profundidade), preservando 100% intactos `TutorOtpService`, `TutorSessionService`, isolamento de guards e expiração absoluta de 30 dias.
- **Views públicas (`home.blade.php`, `store/index.blade.php`)**: links `"Agendar Consulta"`, `"Agendar consulta"`, `"Ver carteira digital"`, `"Acessar resultados"` e `"Agendar no Portal"` apontam diretamente para as rotas autenticadas correspondentes (`portal.appointments.create`, `portal.vaccinations.index`, `portal.exams.index`, `portal.store.index`), permitindo acesso direto para tutores autenticados e captura automática de `url.intended` pelo middleware `auth:tutor` para visitantes.

### 2.3 Contato e Pré-Agendamento (`#contato`) — Fluxo Real e Pendência Operacional
- **Fluxo disponível para tutores cadastrados:**
  - Agendamento online em tempo real pelo Portal do Tutor (`route('portal.appointments.create')` para consultas clínicas e `route('portal.store.index', ['aba' => 'servicos'])` para serviços como Banho & Tosa), protegido por autenticação OTP via WhatsApp, preservação segura do destino pós-login e validação real de disponibilidade e travas de concorrência.
- **Canais oficiais de contato para visitantes:**
  - Exibição dinâmica dos dados reais cadastrados das unidades ativas (`Branch::active()`: endereço, horário configurado em `OnlineOrderConfigService`, telefone/WhatsApp clicável `tel:` e e-mail quando presentes no banco), sem hardcoding ou invenção de contatos.
- **Inexistência de fluxo público de triagem e pré-agendamento implementado:**
  - O formulário demonstrativo do protótipo da Fase 2 (`#quick-booking-form` / `handleBooking()` em `docs/modernizacao/fase2/prototypes/site-institucional.html`) era puramente simulado e **não** foi replicado com sucesso falso na aplicação real.
  - No repositório existe apenas uma migration histórica órfã (`database/migrations/2026_05_13_020007_create_online_bookings_table.php`), **sem Model, Controller, rotas, tela administrativa de triagem, controle de permissões ou fluxo de resposta/notificação**.
- **Decisão de negócio pendente:**
  - A clínica precisa decidir se (a) implementará futuramente um fluxo formal de pré-agendamento para visitantes sem cadastro (definindo responsáveis pela triagem no painel administrativo, permissões, proteção anti-spam/rate-limiting e canal oficial de retorno), ou (b) manterá o primeiro atendimento exclusivamente pelos canais diretos da recepção. Nenhum formulário, tabela ou fluxo novo foi criado nesta rodada.

### 2.4 Acessibilidade e Design System (WCAG 2.1 AA)

#### Contraste calculado (fórmula de luminância relativa WCAG 2.1)
| Combinação (Texto / Fundo) | Token CSS | Antes | Depois | Classificação WCAG 2.1 |
|---|---|---:|---:|---|
| `#FFFFFF` sobre `#B86B4B` | `--ab-terracotta-500` (antes em `.ab-btn-accent` e `.ab-icon-badge`) | **4.01:1** (Reprovado AA) | *Restrito a uso decorativo* | Não usar com texto branco |
| `#FFFFFF` sobre `#9D4F30` | `--ab-terracotta-600` (novo padrão `.ab-btn-accent` e `.ab-icon-badge`) | — | **5.84:1** | **AA Aprovado** (texto normal ≥ 4.5:1) |
| `#FFFFFF` sobre `#8F4B2F` | `--ab-terracotta-700` (links/acentos terrosos) | **6.53:1** | **6.53:1** | **AA+ Aprovado** |
| `#FFFFFF` sobre `#7A3D24` | `--ab-terracotta-800` (hover `.ab-btn-accent`) | — | **8.33:1** | **AAA Aprovado** |
| `#8F4B2F` sobre `#F8ECE6` | `--ab-terracotta-700` / `--ab-terracotta-100` | **5.64:1** | **5.64:1** | **AA Aprovado** |
| `#486B58` sobre `#FFFFFF` / `#FAF8F4` | `--ab-sage-500` (antes `#5B7E6B`: `4.52:1` / `4.29:1`) | `4.52:1` / `4.29:1` | **5.97:1** / **5.63:1** | **AA+ Aprovado** em branco e linho |
| `#FFFFFF` sobre `#264E3F` | `--ab-forest-700` (`.ab-btn-primary`) | **9.36:1** | **9.36:1** | **AAA Aprovado** |
| `#FFFFFF` sobre `#163026` | `--ab-forest-900` (hover primário / rodapé) | **14.14:1** | **14.14:1** | **AAA Aprovado** |
| `#FAF8F4` (78%) sobre `#163026` | `.ab-footer-bottom` (antes 60% = `5.79:1`) | `5.79:1` | **8.70:1** | **AAA Aprovado** |

#### Alvos de toque, estados interativos e semântica
- `.ab-btn-sm`: `min-height` elevado de `38px` para **`44px`** (`var(--ab-touch-min)`).
- `.ab-chip` e input numérico do carrinho público: `min-height` elevado de `40px` para **`44px`**.
- Estados `:disabled` / `[aria-disabled="true"]` e `:active:not(:disabled)` explícitos em `.ab-btn` e `.ab-icon-btn`; `:hover` protegido por `:not(:disabled)`.
- Foco visível por teclado (`:focus-visible`) reforçado em superfícies claras (`#264E3F`) e escuras (`.ab-footer` e `.eco-banner` com `#FAF8F4`).
- Link `"Pular para o conteúdo principal"` (`.ab-skip-link` → `#conteudo-principal`), `aria-label` na busca do catálogo e botões `+ Carrinho`, e `aria-current="page"` na navegação mobile.

---

## 3. Evidências Reais de Testes e Capturas de Tela

### 3.1 Comandos Executados Localmente (PHP 8.4.27 + SQLite `:memory:`)
1. **Suíte Fase 3 (Site Institucional, Loja Pública, Mesclagem Transacional/Idempotente de Carrinho e Preservação de Destino / Anti-Open-Redirect):**
   ```powershell
   $env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit --display-deprecations --display-phpunit-deprecations --testdox tests/Feature/Public/PublicSiteAndStoreTest.php tests/Feature/ExampleTest.php
   ```
   - **Resultado real:** **`OK (21 tests, 208 assertions)`** — `0` falhas, `0` erros, `0` PHPUnit Deprecations.

2. **Suíte Consolidada de Segurança da Fase 1 (15 arquivos):**
   ```powershell
   $env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit --display-deprecations --display-phpunit-deprecations --testdox tests/Feature/Portal/PortalSecurityDeepVerificationTest.php tests/Feature/Portal/PortalSecurityAuditPhase1Test.php tests/Feature/Portal/PortalConsolidationTest.php tests/Feature/Portal/PortalNotificationsTest.php tests/Feature/Portal/PortalStoreOrdersTest.php tests/Feature/Portal/PortalAppointmentsTest.php tests/Feature/Portal/PortalHealthTest.php tests/Feature/Portal/PortalPetsTest.php tests/Feature/Portal/PortalExamsTest.php tests/Feature/Portal/PortalMedicalRecordsTest.php tests/Feature/Portal/PortalPrescriptionsTest.php tests/Feature/Modules/PortalAuthTest.php tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php tests/Feature/PetExamResultsPdfTest.php tests/Feature/Services/PaymentServiceTest.php
   ```
   - **Resultado real:** **`OK (90 tests, 939 assertions)`** — `0` falhas, `0` erros, `0` PHPUnit Deprecations (mantidos visíveis os avisos PHP 8.4 das dependências de terceiros `endroid/qr-code` e `bacon/bacon-qr-code`).

> **Nota de escopo de banco de dados:** As execuções locais e de CI desta rodada utilizam exclusivamente SQLite `:memory:`. A aprovação em SQLite valida regras de negócio, fluxos HTTP, transações, savepoints e restrições UNIQUE, mas **não substitui** a validação futura em MySQL/MariaDB de produção.

### 3.2 Capturas de Tela Atualizadas (Desktop `1440px` e Mobile `500px`)
Armazenadas em `docs/modernizacao/fase3/screenshots/`:
- `01-home-desktop.png` — Hero e Serviços (Desktop)
- `02-home-contato-desktop.png` — Página Inicial completa incluindo Sobre a Clínica, Corpo Clínico (CRMV), Destaques, Experiência Integrada e `#contato` em 2 colunas (Desktop)
- `03-loja-desktop.png` — Loja Virtual Pública com busca, chips de 44px e catálogo real (Desktop)
- `04-produto-desktop.png` — Detalhe de Produto com preço/estoque em tempo real (Desktop)
- `05-carrinho-desktop.png` — Carrinho da Loja Pública (Desktop)
- `06-home-mobile.png` — Página Inicial + Bottom Nav (Mobile)
- `07-loja-mobile.png` — Loja Virtual Pública + filtros + Bottom Nav (Mobile)
- `08-produto-mobile.png` — Detalhe de Produto (Mobile)
- `09-carrinho-mobile.png` — Carrinho da Loja Pública (Mobile)

---

## 4. Pendências Conhecidas e Estado de Branches

- **Pendências fora do escopo autorizado desta rodada:**
  1. Decisão operacional da clínica sobre eventual formulário público de pré-agendamento para visitantes sem cadastro (tabela legada `online_bookings` sem UI/fluxo).
  2. Execução de CI em MySQL/MariaDB (expressamente excluída desta rodada).
  3. Redesenho das telas internas do Portal do Tutor (reservado exclusivamente à Fase 4 após aprovação formal da Fase 3).
- **Integridade de branches e PRs:**
  - `main` (`905b3eb`), `feature/audit-security-corrections` (`313010c`) e PR `#2` (Draft) permanecem intactas e sem merge.
  - A Fase 4 **não** foi iniciada.
