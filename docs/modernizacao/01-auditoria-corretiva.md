# Fase 1 — Auditoria Corretiva e Segurança

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/audit-security-corrections` (criada a partir da `main` em `905b3eb` / `v1.30.0`)  
**Status:** `CONCLUÍDA — AGUARDANDO APROVAÇÃO HUMANA`

---

## 1. Resumo das Correções Implementadas

Todas as vulnerabilidades críticas e altas diagnosticadas na Fase 0 foram corrigidas no fluxo completo (banco de dados, models, policies, controllers, services, listeners, jobs, rotas e testes automatizados), sem alterar a branch `main` e sem executar operações destrutivas em dados de produção.

---

## 2. Detalhamento por Problema Corrigido

### 2.1 Privacidade dos Registros Clínicos (`shared_with_tutor` privado por padrão + proibição de `NULL`) — CRÍTICA
- **Arquivos afetados:**
  - `database/migrations/2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks.php`
  - `app/Models/MedicalRecord.php`, `app/Models/Prescription.php`, `app/Models/HealthCertificate.php`, `app/Models/PetExamResult.php`
  - `app/Policies/MedicalRecordPolicy.php`, `app/Policies/PrescriptionPolicy.php`, `app/Policies/HealthCertificatePolicy.php`
  - `app/Services/Portal/PortalHealthService.php`
  - `app/Http/Controllers/Portal/MedicalRecordController.php`
  - `app/Http/Controllers/PetExamResultController.php`
  - `app/Http/Controllers/PortalPublicationController.php` e `routes/web.php`
- **Problema original:** a migration `2026_12_15_130000` definia `default(true)` em `medical_records`, `prescriptions` e `health_certificates`; queries usavam `orWhereNull('shared_with_tutor')` e Policies verificavam apenas `=== false`, expondo registros clínicos antigos e novos sem autorização explícita.
- **Correção realizada:**
  - Nova migration aditiva e reversível altera o valor padrão de `shared_with_tutor` para `false`, adiciona `shared_at` e `shared_by` para rastreabilidade de autoria e reverte registros sem `shared_by` para `shared_with_tutor = false`.
  - Models definem `$attributes = ['shared_with_tutor' => false]`.
  - Policies exigem estritamente `$model->shared_with_tutor === true` (rejeitando `false` e `null`).
  - Queries de timeline, listagem e documentos exigem estritamente `where('shared_with_tutor', true)`.
  - Criado endpoint autenticado e autorizado `POST /portal-publication/{type}/{id}/toggle` (`PortalPublicationController`), restrito a profissionais autorizados, gravando `shared_by`, `shared_at` e `AuditLog`.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_clinical_records_are_private_by_default_and_null_is_never_authorized`.

---

### 2.2 Exames Legados e Preservação de `SoftDeletes` (`withoutBranch()` vs `withoutGlobalScopes()`) — CRÍTICA
- **Arquivos afetados:**
  - `database/migrations/2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks.php`
  - `app/Models/Exam.php`
  - `app/Policies/ExamPolicy.php` (criada e registrada em `app/Providers/AuthServiceProvider.php`)
  - `app/Policies/PetExamResultPolicy.php` e `app/Policies/PetExamAttachmentPolicy.php`
  - `app/Http/Controllers/Portal/ExamController.php`, `PortalHealthService.php`, `PrescriptionController.php`, `DocumentController.php`, `AppointmentController.php`, `InvoiceController.php`
- **Problema original:**
  1. Exames legados (`exams`) eram listados incondicionalmente para o tutor sem qualquer controle de publicação.
  2. Consultas no Portal e na `PetExamAttachmentPolicy` usavam `withoutGlobalScopes()`, desabilitando também `SoftDeletingScope` em `PetExamResult` e permitindo que exames arquivados/excluídos logicamente continuassem visíveis e com PDFs baixáveis.
- **Correção realizada:**
  - Adicionados `shared_with_tutor` (default `false`), `shared_at` e `shared_by` em `exams`; criada `ExamPolicy`.
  - Substituídas **todas** as ocorrências de `withoutGlobalScopes()` no Portal e nas Policies por `withoutBranch()`, preservando `SoftDeletes`.
  - `PetExamResultPolicy` e `PetExamAttachmentPolicy` verificam explicitamente `!$model->trashed()` e `$result->shared_with_tutor === true`.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_legacy_exams_are_private_by_default_and_soft_deleted_exam_pdfs_are_blocked`.

---

### 2.3 Hardening de Pagamentos e Webhooks — CRÍTICA
- **Arquivos afetados:**
  - `app/Http/Controllers/Portal/InvoiceController.php`
  - `app/Services/Payment/Providers/MercadoPagoProvider.php`
  - `app/Services/PaymentService.php`
  - `routes/api.php`
- **Problema original:**
  1. `GET /portal/invoices/{id}?payment_id=...` invocava `$paymentService->processWebhook()` diretamente em uma requisição GET de visualização.
  2. `MercadoPagoProvider::verifyWebhook()` caía em `simulatedVerifyWebhook()` quando sem credenciais, retornando `'status' => 'paid'` sem pagamento real.
  3. Faltava validação de assinatura HMAC (`x-signature`) quando `webhook_secret` estava configurado, e a baixa de faturas comuns não usava `DB::transaction()` + `lockForUpdate()`.
- **Correção realizada:**
  - Removido completamente o disparo de `processWebhook()` na rota GET `Portal\InvoiceController::show()`.
  - Bloqueado o fallback simulado em `MercadoPagoProvider::verifyWebhook()` (sem credenciais válidas, retorna `null` e registra warning).
  - Adicionada verificação HMAC-SHA256 em `MercadoPagoProvider::verifyWebhookSignature()` acionada automaticamente por `PaymentService::processWebhook()` quando `webhook_secret` está definido (retornando HTTP 401 em falha).
  - Envolvida a baixa de faturas comuns em `DB::transaction()` com `Invoice::withoutBranch()->lockForUpdate()` para garantir idempotência real.
  - Adicionado rate limiting (`throttle:60,1`) na rota de webhook de pagamentos.
- **Testes associados:** `PortalSecurityAuditPhase1Test::test_payment_bypass_via_get_and_simulated_mercadopago_webhook_are_blocked` e `PaymentServiceTest::test_process_webhook_rejects_unauthenticated_mercadopago_and_accepts_signed_pix_psp`.

---

### 2.4 Concorrência em Agendamentos e Reservas de Horário — ALTA
- **Arquivos afetados:**
  - `database/migrations/2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks.php`
  - `app/Models/Appointment.php` e `app/Models/OnlineSlotReservation.php`
  - `app/Services/Portal/PortalAppointmentService.php`
  - `app/Services/OnlineOrders/OnlineReservationService.php`
- **Problema original:** validação de disponibilidade baseada apenas em `SELECT` prévio antes do `INSERT`, sujeita a race condition sob requisições concorrentes.
- **Correção realizada:**
  - Adicionada coluna `slot_lock_key` com índice `UNIQUE` (compatível com SQLite e MySQL, permitindo múltiplos `NULL` para slots cancelados/expirados/concluídos) em `appointments` e `online_slot_reservations`.
  - Serialização em 3 camadas no `PortalAppointmentService` (`book`/`reschedule`) e `OnlineReservationService` (`reserveForOrder`): `Cache::lock` por profissional/data + `DB::transaction()` com `lockForUpdate()` + `slot_lock_key` único no banco, com conversão limpa de `QueryException` em erro de validação amigável e liberação automática de `slot_lock_key = null` em cancelamento/expiração/confirmação.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_concurrent_appointment_and_online_slot_reservations_are_enforced_by_database_lock_key`.

---

### 2.5 Concorrência e Idempotência na Baixa de Estoque — ALTA
- **Arquivos afetados:**
  - `app/Listeners/DeductStockOnPaid.php`
- **Problema original:** para produtos não-fracionados, a validação de saldo ocorria fora de `DB::transaction()`, sem `lockForUpdate()` e sem chave de idempotência.
- **Correção realizada:**
  - Envolvida toda a operação em `DB::transaction()` com checagem de idempotência por `stock_movements.idempotency_key` (`invoice-paid:{invoice_id}:item:{item_id}`), `Product::lockForUpdate()` e proteção estrita contra estoque negativo com log de alerta operacional.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_stock_deduction_is_idempotent_and_never_goes_negative`.

---

### 2.6 Pipeline de Notificações e Configuração de Filas — ALTA
- **Arquivos afetados:**
  - `app/Jobs/DispatchPortalExternalNotificationJob.php` (novo)
  - `app/Services/Portal/PortalNotificationService.php`
  - `config/queue.php`
- **Problema original:** envios externos de WhatsApp/E-mail rodavam síncronos dentro da requisição HTTP sem retentativas/backoff; `config/queue.php` usava fallback `'mysql'` em `failed.database`.
- **Correção realizada:**
  - Criado `DispatchPortalExternalNotificationJob` (`ShouldQueue`, 3 tentativas, backoff `[15, 60, 180]`, revalidação LGPD no momento da execução e idempotência em `notification_logs`).
  - `PortalNotificationService::notify()` persiste o aviso no portal com segurança contra `idempotency_key` concorrente e delega o disparo externo ao Job.
  - Corrigido `config/queue.php` para usar `env('DB_CONNECTION', 'sqlite')` em `failed.database`.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_portal_notifications_dispatch_external_channels_via_queue_job`.

---

### 2.7 Isolamento Cross-Tutor e Separação da API `/api/v1/login` — MÉDIA-ALTA
- **Arquivos afetados:**
  - `app/Http/Controllers/Api/AuthController.php`
  - `routes/api.php`
- **Problema original:** `/api/v1/login` aceitava senha para contas exclusivamente `tutor` e não tinha `throttle` explícito.
- **Correção realizada:**
  - Bloqueio explícito (HTTP 403) para usuários cujo perfil exclusivo seja `tutor` na API de senha (reforçando acesso exclusivo via WhatsApp OTP no Portal).
  - Adicionado `throttle:10,1` em `POST /api/v1/login`.
- **Testes associados:** `PortalSecurityAuditPhase1Test::test_api_v1_login_blocks_tutor_only_password_authentication_and_allows_staff` e `PortalSecurityAuditPhase1Test::test_cross_tutor_idor_is_blocked_across_all_portal_resources`.
