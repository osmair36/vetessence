# Fase 0 — Reconhecimento Técnico e Diagnóstico Inicial

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Versão atual na `main`:** `v1.30.0` (`905b3eb`, sincronizada com `origin/main`)  
**Branch desta etapa:** `feature/modernizacao-fase-0-diagnostico` (branch `main` preservada intacta)  
**Data da auditoria:** 15/12/2026  
**Status:** `AGUARDANDO APROVAÇÃO` (nenhuma alteração de código ou banco de dados realizada nesta fase)

---

## 1. Estado do Repositório e Git

- **Branch principal (`main`):** limpa e sincronizada com `origin/main` no commit `905b3eb` (`release: v1.30.0`), contendo o merge da implementação anterior do Portal do Tutor (`b62c4be` — Fases 1 a 7).
- **Branches existentes no remoto:** `origin/main`, `origin/feat/whatsapp-online-orders`, `origin/feature/portal-amigo-bicho-otp`.
- **Branch criada para a Fase 0:** `feature/modernizacao-fase-0-diagnostico` (isolada da `main`).
- **Segredos / `.env`:** nenhum valor secreto foi lido ou exposto neste diagnóstico; nenhuma configuração de produção foi alterada.

---

## 2. Arquitetura Atual Confirmada no Código

### 2.1 Stack Tecnológica Verificada
| Camada | Tecnologia / Versão Real | Fonte Verificada |
|---|---|---|
| **Runtime PHP** | PHP `8.4.27` (ZTS x64 portátil em `installer/runtime/php/php.exe`; `composer.json` requer `^8.2`) | `composer.json` |
| **Framework** | Laravel `^13.0` (`13.9.0` instalado) | `composer.json` |
| **Banco de Dados** | SQLite padrão (`database/database.sqlite`), suporte a MySQL | `.env.example`, `config/database.php` |
| **Frontend Admin** | AdminLTE `^3.2`, Blade, Livewire `^3.0`, Alpine.js `^3.15`, FullCalendar `^6.1`, Chart.js, TinyMCE, Select2 | `composer.json`, `package.json` |
| **Frontend Portal** | Blade + Tailwind CSS via **CDN** (`cdn.tailwindcss.com`) + FontAwesome via **CDN** (`cdnjs.cloudflare.com`) + `public/css/portal.css` | `resources/views/portal/layouts/app.blade.php` |
| **Autenticação** | Guard `web` (`App\Models\User` — e-mail/senha) + Guard `tutor` (`App\Models\Tutor` — WhatsApp OTP + cookie persistente 30 dias) + `sanctum` (`/api/v1/*`) | `config/auth.php`, `routes/portal.php`, `routes/api.php` |
| **Autorização** | `spatie/laravel-permission ^7.0` + 10 Policies (`PetPolicy`, `AppointmentPolicy`, `InvoicePolicy`, `MedicalRecordPolicy`, `PrescriptionPolicy`, `HealthCertificatePolicy`, `PetExamResultPolicy`, `PetExamAttachmentPolicy`, `OnlineOrderPolicy`, `TutorNotificationPolicy`) | `app/Providers/AuthServiceProvider.php` |
| **Armazenamento** | Discos locais privados `private_exams` (`storage/app/private/exam-attachments`) e `private_pet_photos` (`storage/app/private/pet-photos`), além de `public` (`storage/app/public`) | `config/filesystems.php` |
| **Filas e Agendador** | `QUEUE_CONNECTION` padrão `sync`; `failed.database` configurado com fallback `'mysql'`; agendador em `app/Console/Kernel.php` com 17 tarefas (incluindo `online-orders:expire` a cada minuto e `portal:prune-auth` às 04h) | `config/queue.php`, `app/Console/Kernel.php` |
| **PDF e QR Code** | `barryvdh/laravel-dompdf ^3.0`, `endroid/qr-code ^4.6`, `simplesoftwareio/simple-qrcode ^4.2`, `intervention/image ^2.7` | `composer.json` |
| **Testes** | PHPUnit `^11.0` (`11.5.55`), **450 arquivos de teste** em `tests/` (incluindo 10 suítes dedicadas ao Portal + `OnlineOrdersEndToEndTest`) | `tests/` |

### 2.2 Experiências e Rotas Existentes
1. **Site Institucional Público (`/`):** **inexistente.** Atualmente `routes/web.php:13-15` redireciona `/` diretamente para `/login` (painel administrativo).
2. **Loja Pública:** **parcial.** Existe a loja orientada a link com token do WhatsApp (`/loja/{token}` — `OnlineOrderService` + `OnlineCatalogService` + `OnlineReservationService`) e a loja autenticada dentro do Portal (`/portal/loja`), mas ainda não há catálogo público navegável sem token integrado à experiência institucional.
3. **Portal do Tutor (`/portal/*` — 70 rotas):** implementado de ponta a ponta (login OTP, dashboard, meus pets, saúde/vacinas/exames/documentos, agendamentos, loja/carrinho/pedidos PIX, central de notificações/LGPD, minha conta/sessões/troca de WhatsApp).
4. **Sistema Administrativo (`/dashboard`, `/tutors`, `/pets`, `/appointments`, `/pdv`, `/invoices`, `/online-orders`, etc.):** operacional e amplo, com suporte multi-filial (`BranchScoped`) e RBAC completo.
5. **PWA / Mobile-First:** **não implementado.** Não há `manifest.webmanifest`, ícones PWA, Service Worker nem estratégia de cache estático; o Portal ainda depende de CDNs externos para Tailwind e FontAwesome.

---

## 3. Pontos Fortes da Base Atual

- **Backend único e bem estruturado em Services:** `TutorOtpService`, `TutorSessionService`, `OnlineOrderService`, `OnlineCatalogService`, `OnlineReservationService`, `PortalCartService`, `PortalHealthService`, `PortalAppointmentService`, `PortalAccountService`, `PortalNotificationService` e `PaymentService` evitam duplicação de regras de negócio.
- **Armazenamento privado real para documentos sensíveis:** laudos em PDF (`private_exams`) e fotos de pets (`private_pet_photos`) ficam fora de `public/`, servidos via rotas autenticadas com validação de magic bytes/MIME (`finfo::buffer`).
- **Fluxo OTP + Sessão de 30 dias absolutos sólido na base:** busca por `phone_normalized`, consumo atômico de OTP no banco, bloqueio de telefones ambíguos entre múltiplos tutores, expiração absoluta de 30 dias (sem sliding), troca segura de WhatsApp com domínio de hash separado e revogação de sessões.
- **Recálculo server-side na loja e reserva de 30 minutos:** `OnlineOrderService::createOrder()` e `PortalCartService::summarize()` ignoram preços vindos do navegador, aplicam conferência manual de entrega (Opção A) e tratam pagamentos atrasados (`paid_late`).
- **Base de testes automatizados existente:** 450 arquivos de teste no repositório; suíte do Portal + OnlineOrders com 65 testes (621 asserções) executados em `v1.30.0` (a serem reexecutados e expandidos com novos cenários de segurança na Fase 1).

---

## 4. Problemas Críticos e Riscos Técnicos Identificados (Auditoria Real do Código)

Os achados abaixo foram verificados diretamente no código-fonte atual e definem o escopo obrigatório da **Fase 1 — Auditoria Corretiva e Segurança**, antes de qualquer modernização visual.

### Risco #1 — CRÍTICO (Privacidade Clínica): `shared_with_tutor` permissivo por padrão e `NULL` tratado como autorizado
- **Onde:**
  - `database/migrations/2026_12_15_130000_add_portal_publication_fields_to_clinical_records.php` (linhas 14, 28, 36): define `default(true)` em `medical_records`, `prescriptions` e `health_certificates`.
  - `app/Services/Portal/PortalHealthService.php` (linhas 37, 186, 325, 401) e `app/Http/Controllers/Portal/MedicalRecordController.php` (linhas 33, 55): usam `where('shared_with_tutor', true)->orWhereNull('shared_with_tutor')`.
  - `app/Policies/MedicalRecordPolicy.php:24`, `app/Policies/PrescriptionPolicy.php:20` e `app/Policies/HealthCertificatePolicy.php:24`: verificam apenas `if ($model->shared_with_tutor === false) return false;`, autorizando valores `NULL`!
- **Impacto:** todo prontuário, receita e certificado histórico ou recém-criado é exposto automaticamente ao tutor sem ação explícita do profissional. Falta também ação administrativa explícita (com auditoria e metadados `shared_at`/`shared_by`) para publicar/despublicar prontuários, receitas e certificados.

### Risco #2 — CRÍTICO (Exames Legados e SoftDeletes): Exposição incondicional de `Exam` legado e `withoutGlobalScopes()` anulando `SoftDeletes`
- **Onde:**
  - `app/Http/Controllers/Portal/ExamController.php:54-60` e `app/Services/Portal/PortalHealthService.php:136-155`: consultam todos os registros da tabela legada `exams` (`Exam::withoutGlobalScopes()->whereIn('pet_id', $petIds)`) sem nenhum controle de publicação explícita (`shared_with_tutor`).
  - `app/Http/Controllers/Portal/ExamController.php:39`, `app/Services/Portal/PortalHealthService.php:98,347` e `app/Policies/PetExamAttachmentPolicy.php:68`: usam `withoutGlobalScopes()` em `PetExamResult` (que usa `SoftDeletes`!).
- **Impacto:**
  1. Exames antigos não revisados/publicados aparecem no Portal apenas por pertencerem ao pet.
  2. `withoutGlobalScopes()` remove também o `SoftDeletingScope`, permitindo que **exames arquivados/excluídos logicamente** (`deleted_at IS NOT NULL`) continuem visíveis e com PDFs baixáveis por URL direta autenticada. Deve-se usar `withoutBranch()` (preservando `SoftDeletes`).

### Risco #3 — CRÍTICO (Pagamentos / Fraude): Confirmação simulada de pagamento em `MercadoPagoProvider` e disparo de webhook via `GET ?payment_id=`
- **Onde:**
  - `app/Http/Controllers/Portal/InvoiceController.php:49-56`: uma requisição `GET /portal/invoices/{id}?payment_id=...` chama diretamente `$paymentService->processWebhook($invoice->gateway, [...])` sem `$request` e sem validação criptográfica de webhook.
  - `app/Services/Payment/Providers/MercadoPagoProvider.php:66-70` e `538-551`: quando `hasCredentials()` é `false` (mesmo com `is_sandbox = false`), `verifyWebhook()` delega para `simulatedVerifyWebhook()`, que retorna **`'status' => 'paid'`** para qualquer payload com `action = payment.*`!
  - `app/Services/Payment/Providers/MercadoPagoProvider.php:46-71`: mesmo com credenciais configuradas, não valida assinatura HMAC (`x-signature`) do webhook antes de processar; e `PaymentService::processWebhook()` (linhas 300–318) atualiza faturas comuns fora de `DB::transaction()` + `lockForUpdate()`.
- **Impacto:** risco severo de fraude/baixa indevida de faturas e pedidos sem pagamento real; viola a regra estrita de nunca simular confirmação de pagamento.

### Risco #4 — ALTO (Concorrência em Agendamentos e Reservas de Horário): Race condition na criação simultânea
- **Onde:**
  - `app/Services/Portal/PortalAppointmentService.php:62-91` e `160-182`: executa `SELECT` (`isSlotAvailable` + `hasOverlap`) seguido de `INSERT`/`UPDATE` sem lock exclusivo de escrita nem restrição de unicidade no banco.
  - `app/Services/OnlineOrders/OnlineReservationService.php:73-102`: cria `OnlineSlotReservation` após `checkSlotAvailability()` sem lock/restrição de banco para impedir dupla reserva concorrente.
- **Impacto:** duas requisições simultâneas para o mesmo veterinário/data/horário (em SQLite ou MySQL) podem aprovar a leitura ao mesmo tempo e criar dois agendamentos ou duas reservas para o mesmo slot.

### Risco #5 — ALTO (Concorrência e Idempotência no Estoque): Baixa não atômica em `DeductStockOnPaid`
- **Onde:** `app/Listeners/DeductStockOnPaid.php:49-64`.
- **Impacto:** para produtos não-fracionados, a checagem `if ($item->product->stock < $item->quantity)` ocorre **fora** de `DB::transaction()`, sem `lockForUpdate()`, sem verificação de idempotência por `invoice_item` (diferente do fluxo fracionado) e silenciando estoque insuficiente sem registro operacional. Dois dispatches concorrentes podem gerar baixa duplicada ou estoque negativo.

### Risco #6 — ALTO (Pipeline de Notificações e Filas): Envio externo síncrono na requisição HTTP e configuração inconsistente de filas
- **Onde:**
  - `app/Services/Portal/PortalNotificationService.php:65-110`: dispara chamadas HTTP externas (WhatsApp e E-mail) de forma **síncrona** dentro da requisição web, sem Job enfileirável, sem política de retentativas/backoff e enviando texto livre ao WhatsApp (que falha fora da janela de 24h na Meta Cloud API se não usar template ou fallback estruturado).
  - `config/queue.php:16,89`: `default = sync` e `failed.database` usa fallback `'mysql'` (incompatível com SQLite padrão quando `DB_CONNECTION` não é explicitado).
- **Impacto:** lentidão/timeout nas ações do tutor ou da equipe quando a API externa oscila, perda silenciosa de entregas sem retentativa controlada e ausência de monitoramento de falhas em `failed_jobs`.

### Risco #7 — MÉDIO-ALTO (Autenticação API / Isolamento): `POST /api/v1/login` sem bloqueio explícito para perfil exclusivo `tutor` e sem rate limit rígido
- **Onde:** `app/Http/Controllers/Api/AuthController.php:13-46` e `routes/api.php:22`.
- **Impacto:** enquanto `/login` (web) bloqueia contas com perfil exclusivo `tutor` (exigindo WhatsApp OTP), `POST /api/v1/login` permite login por e-mail/senha para qualquer `User` com `canAuthenticate() === true` e não possui `throttle` dedicado na rota.

### Risco #8 — MÉDIO (Frontend, Performance e Dependências): CDNs externos no Portal, ausência de PWA e dependências antigas
- **Onde:**
  - `resources/views/portal/layouts/app.blade.php:10-11`: carrega `cdn.tailwindcss.com` (compilador JIT em runtime no navegador — pesado em celulares intermediários e indisponível offline) e FontAwesome CDN.
  - `package.json`: `laravel-mix ^6.0.6`, `tailwindcss ^3.1.0`, `axios ^0.21` (versão legada), `endroid/qr-code ^4.6` e `simplesoftwareio/simple-qrcode ^4.2` gerando avisos de deprecation no PHP 8.4 (parâmetros nullable implícitos em `vendor/`).
  - `routes/web.php`: ausência de site institucional público em `/` e de catálogo público navegável sem token.

---

## 5. Dependências Relevantes e Pontos de Atenção

- **Avisos de depreciação em PHP 8.4:** bibliotecas de terceiros (`endroid/qr-code`, `bacon/bacon-qr-code`, `simplesoftwareio/simple-qrcode`) emitem `PHP Deprecated` sob PHP 8.4; funcionam, mas devem ser monitoradas em futuras atualizações de pacotes.
- **Integrações externas reais pendentes de credenciais/ambiente:**
  - WhatsApp Cloud API (Meta): depende de `Access Token`, `Phone Number ID`, `WABA ID` e template `AUTHENTICATION` (`tutor_login_otp`) aprovado no WhatsApp Manager.
  - PSP PIX Dinâmico (`GenericPixPspProvider`): depende de cadastro das credenciais reais do PSP em **Financeiro → Gateways de Pagamento** e URL pública HTTPS para recebimento dos webhooks assinados.
- **SQLite vs. Concorrência:** SQLite usa travamento no nível do arquivo de banco (suporta `BEGIN IMMEDIATE` e índices únicos parciais `WHERE ...`); todas as correções de concorrência da Fase 1 serão projetadas para funcionar de forma confiável tanto em SQLite quanto em MySQL.

---

## 6. Inventário de Testes Existentes

- **Total de arquivos de teste no repositório:** `450` arquivos `*Test.php` sob `tests/`.
- **Suíte dedicada ao Portal do Tutor e Pedidos Online (11 arquivos):**
  1. `tests/Feature/Modules/PortalAuthTest.php`
  2. `tests/Feature/Portal/PortalPetsTest.php`
  3. `tests/Feature/Portal/PortalHealthTest.php`
  4. `tests/Feature/Portal/PortalExamsTest.php`
  5. `tests/Feature/Portal/PortalMedicalRecordsTest.php`
  6. `tests/Feature/Portal/PortalPrescriptionsTest.php`
  7. `tests/Feature/Portal/PortalAppointmentsTest.php`
  8. `tests/Feature/Portal/PortalStoreOrdersTest.php`
  9. `tests/Feature/Portal/PortalNotificationsTest.php`
  10. `tests/Feature/Portal/PortalConsolidationTest.php`
  11. `tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php`
- **Lacunas de testes a cobrir na Fase 1:**
  - Privacidade default `false` e rejeição explícita de `NULL` para `MedicalRecord`, `Prescription`, `HealthCertificate` e `Exam` legado;
  - Bloqueio de acesso a `PetExamResult` e `PetExamAttachment` soft-deleted;
  - Concorrência/dupla reserva de horário em `PortalAppointmentService` e `OnlineReservationService`;
  - Idempotência e bloqueio de estoque negativo em `DeductStockOnPaid`;
  - Bloqueio de pagamento simulado no `MercadoPagoProvider` e remoção do bypass via `GET ?payment_id=`;
  - Dispatch resiliente (Job/fila + idempotência + retentativas) no pipeline de notificações;
  - Bloqueio de login por senha para tutores em `/api/v1/login` e cobertura completa de isolamento cross-tutor (IDOR em todos os endpoints).

---

## 7. Plano Detalhado de Execução — Fase 1 (Auditoria Corretiva e Segurança)

Após sua aprovação, a **Fase 1** será executada em uma branch dedicada (`feature/audit-security-corrections`) com o seguinte roteiro:

1. **Privacidade Clínica Estrita (§6.1 e §6.2):**
   - Nova migration aditiva e reversível:
     - Altera o default de `shared_with_tutor` para `false` em `medical_records`, `prescriptions` e `health_certificates`, adicionando `shared_at` e `shared_by` (para trilha de autoria de publicação) e adicionando `shared_with_tutor` (default `false`), `shared_at`, `shared_by` na tabela legada `exams`.
     - **Atenção a dados existentes:** novos registros nascem privados (`false`); para registros antigos existentes em bancos já migrados pela `2026_12_15_130000` (onde `shared_with_tutor` recebeu `true` automaticamente sem `shared_by`), reverter para `false` onde `shared_by IS NULL` (preservando exclusivamente registros explicitamente publicados por profissional), garantindo que nenhum dado histórico seja exposto sem autorização!
   - Atualizar `MedicalRecordPolicy`, `PrescriptionPolicy`, `HealthCertificatePolicy`, `PortalHealthService`, `MedicalRecordController`, `ExamController` e `PetExamAttachmentPolicy` para:
     - Exigir estritamente `shared_with_tutor === true` (jamais aceitar `NULL` ou `false`);
     - Substituir `withoutGlobalScopes()` por `withoutBranch()` (preservando `SoftDeletes` em `PetExamResult`/`PetExamAttachment`);
     - Aplicar filtro estrito `shared_with_tutor = true` também em `Exam` legado;
     - Disponibilizar ações administrativas autenticadas e auditadas para o profissional publicar/despublicar prontuários, receitas, certificados e exames legados no Portal.
2. **Hardening de Pagamentos e Webhooks (§6.6):**
   - Remover a chamada a `$paymentService->processWebhook()` via `GET ?payment_id=` em `Portal\InvoiceController::show()`.
   - Bloquear `simulatedVerifyWebhook()` em `MercadoPagoProvider` (jamais retornar `paid` sem credenciais válidas e verificação real da API/assinatura); exigir validação de assinatura HMAC/header quando configurado e nunca aceitar payload não autenticado.
   - Envolver a baixa de faturas comuns em `PaymentService::processWebhook()` com `DB::transaction()` + `lockForUpdate()` para idempotência real.
3. **Proteção Transacional e de Integridade contra Concorrência (§6.4 e §6.5):**
   - Criar índice único parcial (ou tabela de lock de slot / `slot_lock_key` único para agendamentos ativos) garantindo no banco de dados (SQLite e MySQL) que dois agendamentos ou reservas ativas concorrentes não possam ocupar o mesmo profissional/data/horário simultaneamente, com tratamento amigável de `QueryException` convertida em `ValidationException`.
   - Endurecer `DeductStockOnPaid` com `DB::transaction()`, `Product::lockForUpdate()`, checagem de idempotência por `invoice:{id}:item:{id}` e guarda contra estoque negativo.
4. **Pipeline de Notificações Resiliente (§6.7):**
   - Criar Job dedicado `DispatchPortalExternalNotificationJob` (com `tries = 3`, backoff progressivo, log estruturado em `NotificationLog`, idempotência garantida e uso seguro de fila/driver).
   - Corrigir `config/queue.php` (`failed.database` respeitando `DB_CONNECTION` padrão `sqlite`).
5. **Endurecimento de Auth API e Isolamento Cross-Tutor (§6.3 e §6.8):**
   - Bloquear contas exclusivamente `tutor` em `POST /api/v1/login` e aplicar `throttle` na rota.
   - Validar todos os endpoints do Portal contra IDOR (manipulação de IDs de pets, prontuários, exames, anexos, receitas, certificados, agendamentos, pedidos, faturas, notificações e sessões).
6. **Testes e Entregáveis Obrigatórios da Fase 1 (§6.9):**
   - Executar toda a suíte existente + novos testes de segurança, concorrência, pagamentos e privacidade.
   - Produzir:
     - `docs/modernizacao/01-auditoria-corretiva.md`
     - `docs/modernizacao/01-matriz-de-riscos.md`
     - `docs/modernizacao/01-evidencias-de-testes.md`

---

## 8. Roadmap das Demais Fases (Somente Após Aprovação Incremental)

- **Fase 2 — Identidade Visual e Protótipos:** Design System premium (verde profundo, verde suave, areia, off-white, tons terrosos) + protótipos HTML/visuais desktop e mobile do Site, Loja e Portal (`docs/modernizacao/02-identidade-visual-e-prototipos.md`).
- **Fase 3 — Site Institucional e Loja Pública:** Home institucional em `/` com dados reais da clínica, catálogo público navegável sem token, carrinho híbrido (visitante → associação/OTP no checkout) reutilizando 100% de `OnlineOrderService`.
- **Fase 4 — Redesenho do Portal do Tutor:** Aplicação do novo Design System ao Portal sem perder nenhuma funcionalidade existente, removendo dependências pesadas de CDN.
- **Fase 5 — PWA e Mobile-First:** Manifest, ícones, Service Worker com cache seguro (estritamente estático/público — nunca cacheando dados clínicos/financeiros privados) e fluxo de instalação.
- **Fase 6 — Performance, Acessibilidade e Qualidade:** Otimização de imagens, lazy loading, bundle local, auditoria de N+1/índices e conformidade de acessibilidade.
- **Fase 7 — Validação Final e Homologação:** Testes integrados completos e entrega de `docs/modernizacao/07-relatorio-final-homologacao.md`.
