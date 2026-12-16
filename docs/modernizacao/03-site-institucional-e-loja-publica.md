# Fase 3 — Site Institucional e Loja Virtual Pública Integrada (Consolidado após Rodada de Correções)

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/phase3-site-and-public-store` (baseada em `feature/phase2-visual-prototypes` / `5cf2c51`)  
**Commit base da rodada de correções:** `7bf2731a146c8401d9ffd32de899426ca6068aca`  
**Status:** `PRONTO PARA REVISÃO — AGUARDANDO APROVAÇÃO HUMANA`

---

## 1. Resumo da Entrega

A **Fase 3** transforma a raiz pública (`/`) e a vitrine comercial (`/loja`) do Amigo Bicho na identidade visual aprovada na Fase 2 (`Fraunces` + `Plus Jakarta Sans`, paleta botânica com conformidade WCAG 2.1 AA), alimentada **100% por dados reais do banco** e reutilizando integralmente o backend existente (`OnlineCatalogService`, `PortalCartService`, `OnlineOrderService`, `TutorOtpService`, `TutorSessionService`).

Na **rodada corretiva autorizada**, foram sanados os 5 pontos identificados na revisão técnica:
1. **Mesclagem segura do carrinho de visitante (`GuestCartService::mergeIntoTutorCart`)**: remoção por item somente dos produtos transferidos com sucesso; preservação dos itens rejeitados na sessão visitante com retorno estruturado (`merged`, `skipped`, `merged_items`, `rejected_items`, `remaining_count`) e alertas claros ao tutor; revalidação estrita no servidor de disponibilidade, estoque e preço; idempotência contra duplicações.
2. **Preservação segura do destino de agendamento (`PortalRedirectSanitizer` + `OtpLoginController` + views públicas)**: CTAs públicos (`Agendar Consulta`, carteira de vacinação, resultados de exames, serviços online) preservam o destino legítimo durante o fluxo OTP WhatsApp; validação rigorosa bloqueia open redirects externos, protocol-relative (`//evil`), path traversal, rotas inexistentes e rotas administrativas (`/dashboard`, `/users`, `/portal/logout`).
3. **Coerência no bloco de Contato e Agendamento (`#contato`)**: análise formal comparando o protótipo da Fase 2 vs. infraestrutura real do sistema; ausência de formulário simulado; preservação do layout editorial em 2 colunas com unidades reais e canais oficiais de agendamento; pendência operacional formalmente documentada.
4. **Acessibilidade e Design System (WCAG 2.1 AA)**: correção do contraste do terracota com texto branco (`#B86B4B` `4.01:1` → `--ab-terracotta-600: #9D4F30` **`5.84:1` AA** e hover `--ab-terracotta-800: #7A3D24` **`8.33:1` AAA**), adequação de alvos de toque (`.ab-btn-sm` e `.ab-chip` com `min-height: 44px`), estados `:focus-visible`, `:active` e `:disabled`, skip link e atributos ARIA.
5. **Testes automatizados e CI real no GitHub Actions**: ampliação de 4 para **15 testes E2E/segurança** em `PublicSiteAndStoreTest.php` (+ `ExampleTest.php` = 16 testes, 137 asserções) somados aos **90 testes / 939 asserções** da Fase 1 sem regressões, com execução real em `.github/workflows/phase1-ci.yml` na branch `feature/phase3-site-and-public-store`.

---

## 2. Detalhamento Técnico das Correções

### 2.1 Carrinho de Visitante (`app/Services/Public/GuestCartService.php`)
- **`addProduct()`**: grava `seen_unit_price` calculado exclusivamente no servidor (nunca do navegador) para detectar alterações de preço entre adição e login OTP.
- **`mergeIntoTutorCart(Request $request, Tutor $tutor)`**:
  - Executa `$this->reservations->expireStaleOrders($this->notifier)` antes da transferência.
  - Itera item a item:
    - Sucesso em `PortalCartService::addProduct()`: remove o item da sessão visitante (evitando duplicação em reexecuções), calcula se houve alteração de preço no servidor (`price_changed`, `previous_unit_price`, `current_unit_price`) e registra em `merged_items`.
    - Falha (`ValidationException` ou dados inválidos): **preserva o item** na sessão visitante (`$remaining[$key]`), extrai o motivo real do servidor e registra em `rejected_items`.
  - Só limpa `public_store_cart` quando `$remaining` estiver vazio; caso contrário grava apenas os itens rejeitados.
- **`formatMergeFeedback(array $mergeResult)`**: gera mensagens de `status` (transferência parcial e aviso de preço atualizado pelo servidor) e `errors` (cada item rejeitado com motivo exato), exibidos automaticamente pelo layout existente do Portal do Tutor (`resources/views/portal/layouts/app.blade.php`) sem redesenhar telas do Portal.

### 2.2 Preservação do Destino de Agendamento e Proteção Anti-Open-Redirect
- **Novo serviço dedicado:** `app/Services/Portal/PortalRedirectSanitizer.php`
  - Valida tanto caminhos relativos (`/portal/...`) quanto URLs completas da mesma origem (`$request->getHost()` e porta).
  - Bloqueia caracteres de controle (`\r`, `\n`, `\0`), barras invertidas `\`, credenciais `user@host`, URLs protocol-relative (`//evil.example`), esquemas inválidos (`javascript:`, `data:`), path traversal (`..`), rotas inexistentes, rotas administrativas (`/dashboard`, `/users`) e rotas de autenticação (`/portal/login`, `/portal/logout`).
  - Confirma via `Route::getRoutes()->match()` que o destino corresponde a uma rota GET real com prefixo `portal.` protegida pelo middleware `auth:tutor`, retornando sempre caminho relativo normalizado.
- **`OtpLoginController::create()` e `verify()`**: sanitizam qualquer parâmetro `destino`/`intended` na entrada e também o valor `url.intended` na sessão antes do redirecionamento final pós-OTP (defesa em profundidade), preservando 100% intactos `TutorOtpService`, `TutorSessionService`, isolamento de guards e expiração absoluta de 30 dias.
- **Views públicas (`home.blade.php`, `store/index.blade.php`)**: links `"Agendar Consulta"`, `"Agendar consulta"`, `"Ver carteira digital"`, `"Acessar resultados"` e `"Agendar no Portal"` apontam diretamente para as rotas autenticadas correspondentes (`portal.appointments.create`, `portal.vaccinations.index`, `portal.exams.index`, `portal.store.index`), permitindo acesso direto para tutores autenticados e captura automática de `url.intended` pelo middleware `auth:tutor` para visitantes.

### 2.3 Comparativo Protótipo Fase 2 vs. Implementação Real (`#contato`)
- **O que existia no protótipo da Fase 2 (`docs/modernizacao/fase2/prototypes/site-institucional.html`):**
  - Formulário demonstrativo `"Solicitar Agendamento"` (`#quick-booking-form`) com campos: `Seu nome`, `WhatsApp`, `Nome e espécie do pet`, `Serviço desejado` e `Observações`, disparando `handleBooking(event)` em JavaScript local com toast simulado (`"Solicitação recebida... No sistema real, enviamos confirmação pelo WhatsApp."`).
- **Auditoria da infraestrutura real no repositório:**
  - Existe apenas uma migration histórica órfã (`database/migrations/2026_05_13_020007_create_online_bookings_table.php`), **sem Model, sem Controller, sem rotas, sem fila/tela administrativa de triagem e sem fluxo de resposta/notificação**.
- **Solução aplicada em `resources/views/public/home.blade.php` (`#contato`):**
  - **Nenhuma mensagem simulada ou formulário falso** foi mantido.
  - Preservou-se a composição visual em 2 colunas (`.contact-grid`):
    - **Coluna esquerda:** unidades ativas reais (`Branch::active()`), endereço, horário configurado (`$storeConfig`), telefone/WhatsApp clicável (`tel:`) e e-mail.
    - **Coluna direita (`Agendamento e Atendimento`):** distingue com clareza os dois fluxos reais — (1) tutores cadastrados agendam em tempo real na agenda oficial pelo Portal OTP (`portal.appointments.create`), respeitando disponibilidade e travas de concorrência; (2) visitantes de primeiro atendimento são orientados aos canais diretos da recepção.
- **Decisão de negócio pendente (documentada):**
  - Ativar um formulário público de solicitação para visitantes sem cadastro exige definir: (a) quem faz a triagem no painel administrativo (ativar `online_bookings` com tela dedicada + permissões + anti-spam/rate-limit), ou (b) direcionar primeiro contato exclusivamente para atendimento via WhatsApp/telefone oficial.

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
1. **Suíte Fase 3 (Site Institucional, Loja Pública, Mesclagem de Carrinho e Preservação de Destino / Anti-Open-Redirect):**
   ```powershell
   $env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit --display-deprecations --display-phpunit-deprecations --testdox tests/Feature/Public/PublicSiteAndStoreTest.php tests/Feature/ExampleTest.php
   ```
   - **Resultado real:** **`OK (16 tests, 137 assertions)`** — `0` falhas, `0` erros, `0` PHPUnit Deprecations.

2. **Suíte Consolidada de Segurança da Fase 1 (15 arquivos):**
   ```powershell
   $env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit --display-deprecations --display-phpunit-deprecations --testdox tests/Feature/Portal/PortalSecurityDeepVerificationTest.php tests/Feature/Portal/PortalSecurityAuditPhase1Test.php tests/Feature/Portal/PortalConsolidationTest.php tests/Feature/Portal/PortalNotificationsTest.php tests/Feature/Portal/PortalStoreOrdersTest.php tests/Feature/Portal/PortalAppointmentsTest.php tests/Feature/Portal/PortalHealthTest.php tests/Feature/Portal/PortalPetsTest.php tests/Feature/Portal/PortalExamsTest.php tests/Feature/Portal/PortalMedicalRecordsTest.php tests/Feature/Portal/PortalPrescriptionsTest.php tests/Feature/Modules/PortalAuthTest.php tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php tests/Feature/PetExamResultsPdfTest.php tests/Feature/Services/PaymentServiceTest.php
   ```
   - **Resultado real:** **`OK (90 tests, 939 assertions)`** — `0` falhas, `0` erros, `0` PHPUnit Deprecations (apenas avisos PHP 8.4 já documentados nas dependências de terceiros `endroid/qr-code` e `bacon/bacon-qr-code`).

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
