# Fase 1 — Auditoria Corretiva e Segurança (Revisão Consolidada)

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/audit-security-corrections` (criada a partir da `main` em `905b3eb` / `v1.30.0`)  
**Status:** `PRONTO PARA REVISÃO — AGUARDANDO APROVAÇÃO HUMANA`

---

## 1. Resumo das Correções Implementadas (Incluindo Rodada de Revisão)

Todas as vulnerabilidades críticas e altas diagnosticadas na Fase 0 — acrescidas dos **6 pontos levantados na revisão preliminar da Fase 1** — foram corrigidas no fluxo completo (migration, models, policies, controllers, services, listeners, jobs, rotas e testes automatizados), sem alterar a branch `main` e sem executar operações destrutivas em dados de produção.

---

## 2. Detalhamento por Domínio

### 2.1 Privacidade Clínica e Política Honesta de Reversibilidade da Migration
- **Arquivos:**
  - `database/migrations/2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks.php`
  - `app/Models/{MedicalRecord,Prescription,HealthCertificate,Exam,PetExamResult}.php`
  - `app/Policies/{MedicalRecordPolicy,PrescriptionPolicy,HealthCertificatePolicy,ExamPolicy,PetExamResultPolicy,PetExamAttachmentPolicy}.php`
  - `app/Services/Portal/PortalHealthService.php`
  - `app/Http/Controllers/Portal/{ExamController,MedicalRecordController,PrescriptionController,DocumentController}.php`
- **Correções aplicadas:**
  - `shared_with_tutor` alterado para `default(false)` (NOT NULL) em `medical_records`, `prescriptions` e `health_certificates`, com adição de `shared_at` e `shared_by`; registros sem `shared_by` revertidos para `false`.
  - Tabela legada `exams` recebeu `shared_with_tutor` (`default(false)`), `shared_at`, `shared_by` e `ExamPolicy`.
  - Todas as Policies exigem estritamente `$model->shared_with_tutor === true` (`false` e `null` sempre negados).
  - Todas as chamadas ativas de `withoutGlobalScopes()` no Portal, Policies e `VetAvailabilityService` foram substituídas por `withoutBranch()`, preservando `SoftDeletingScope` em `PetExamResult` e `PetExamAttachment`.
- **Esclarecimento explícito sobre reversibilidade da migration:**
  - **Estrutura aditiva:** `down()` remove com segurança `slot_lock_key`, `shared_at`, `shared_by` e `exams.shared_with_tutor` sem erro SQL.
  - **Dados de visibilidade clínica (INTENCIONALMENTE IRREVERSÍVEL):** `down()` **NÃO** restaura `default(true)` nem re-expõe registros que foram convertidos para `shared_with_tutor = false`. Reverter privacidade em rollback violaria proteção de dados clínicos/LGPD. Para retornar ao estado anterior de dados, é obrigatório restaurar o backup pré-migração do banco.

---

### 2.2 Publicação Clínica com Isolamento entre Unidades e Permissões Granulares
- **Arquivos:**
  - `app/Http/Controllers/PortalPublicationController.php`
  - `app/Http/Controllers/PetExamResultController.php`
  - `routes/web.php`
- **Correções aplicadas (revisão):**
  - Removido atalho amplo por papel (`veterinario`/`admin`): `PortalPublicationController::toggle()` exige estritamente permissão granular específica (`medical-records.edit`, `prescriptions.edit`, `health-certificates.edit` ou `exams.edit`), além de `super-admin`.
  - Adicionada trava **fail-closed de isolamento entre unidades** (`assertUserCanManageRecordBranch()`): usuários comuns (incluindo veterinários e administradores locais) **não podem** publicar ou revogar registros de outra unidade (`403 Forbidden`). Acesso multi-unidade é permitido somente para `super-admin` ou usuários com permissão expressa `branches.manage`.
  - Mesma verificação de isolamento de unidade aplicada em `PetExamResultController::togglePortalShare()` (somada ao `BranchScope` nativo do route-model binding).
- **Testes associados:** `PortalSecurityDeepVerificationTest::test_clinical_publication_enforces_strict_branch_isolation_and_granular_permissions` e `PortalSecurityAuditPhase1Test::test_clinical_records_are_private_by_default_and_null_is_never_authorized`.

---

### 2.3 Concorrência Real em Agendamentos, Sobreposições Parciais e Reservas Online
- **Arquivos:**
  - `app/Services/Portal/PortalAppointmentService.php`
  - `app/Services/OnlineOrders/OnlineReservationService.php`
  - `app/Services/OnlineOrders/OnlineScheduleService.php`
  - `app/Services/VetAvailabilityService.php`
  - `app/Models/{Appointment,OnlineSlotReservation}.php`
- **Correções aplicadas (revisão):**
  - Unificado o escopo de lock `slot-booking:vet:{$vetId}:{$date}` entre `PortalAppointmentService` e `OnlineReservationService` (mesmo mutex sob driver `file` / `database` / `redis`).
  - Adquirida trava real de escrita no banco dentro de `DB::transaction()`: em SQLite (`PRAGMA busy_timeout = 5000` + upgrade imediato para `RESERVED` write lock no registro do profissional) e em MySQL/PostgreSQL (`lockForUpdate()`), além do índice `UNIQUE` em `slot_lock_key`.
  - **Bug real corrigido em `OnlineScheduleService::getVetServiceSlots()` (linha 134):** a condição `if (empty($slot['available']))` descartava todos os horários veterinários retornados por `VetAvailabilityService::getSlotsForVet()` (que não inclui a chave `available`), fazendo o serviço online cair em reserva sem `professional_id`. Corrigido para `array_key_exists('available', $slot) && empty($slot['available'])`.
  - **Reforço em `VetAvailabilityService::isSlotAvailable()`:** valida diretamente janela do turno, antecedência mínima, ausência de folga e **sobreposição parcial ou total** contra `Appointment` e `OnlineSlotReservation` (incluindo reservas por capacidade da unidade sem profissional atribuído).
- **Testes reais de concorrência criados:**
  - `PortalSecurityDeepVerificationTest::test_real_parallel_processes_prevent_same_slot_partial_overlap_and_concurrent_reschedule` (usa 2 processos PHP paralelos via `proc_open` + `tests/Support/concurrency_worker.php` sobre SQLite físico em modo WAL e driver de cache `file`, testando `10:00 vs 10:00`, sobreposição parcial `14:00 vs 14:15` e reagendamento concorrente `16:00 vs 16:00`).
  - `PortalSecurityDeepVerificationTest::test_portal_booking_and_online_service_reservation_mutually_block_same_and_overlapping_slots`.

---

### 2.4 Webhooks Fail-Closed, Anti-Replay e Validação de Transação
- **Arquivos:**
  - `app/Services/PaymentService.php`
  - `app/Services/Payment/Providers/MercadoPagoProvider.php`
  - `app/Services/Payment/Providers/GenericPixPspProvider.php`
  - `app/Http/Controllers/Portal/InvoiceController.php`
  - `routes/api.php`
- **Correções aplicadas (revisão):**
  - Removido disparo de webhook via `GET /portal/invoices/{id}?payment_id=`.
  - Removido fallback simulado em `MercadoPagoProvider::verifyWebhook()`.
  - **Fail-closed absoluto:** `PaymentService::processWebhook()` e `MercadoPagoProvider::verifyWebhookSignature()` agora **rejeitam com HTTP 401 (`unauthorized: true`)** qualquer webhook quando `webhook_secret` estiver ausente/vazio, sem exceção silenciosa.
  - **Anti-replay:** janela máxima de 5 minutos (`300s`) validada no parâmetro `ts` do `x-signature` do Mercado Pago e no cabeçalho `X-Webhook-Timestamp` do `GenericPixPspProvider`.
  - **Validação de integridade da transação:** rejeita divergência de `gateway_id` entre webhook e fatura (cross-gateway spoofing → HTTP 401), divergência de `gateway_transaction_id` e divergência de `amount` (> R$ 0,01), com baixa transacional `lockForUpdate()`.
- **Testes associados:** `PortalSecurityDeepVerificationTest::test_webhooks_fail_closed_without_secret_reject_replays_and_block_cross_gateway_spoofing`, `PortalSecurityAuditPhase1Test::test_payment_bypass_via_get_and_simulated_mercadopago_webhook_are_blocked` e `PaymentServiceTest`.

---

### 2.5 Estoque e Idempotência (`DeductStockOnPaid`)
- **Arquivo:** `app/Listeners/DeductStockOnPaid.php`
- **Correções aplicadas:** transação com `Product::lockForUpdate()`, verificação de idempotência por `stock_movements.idempotency_key` (`invoice-paid:{invoice_id}:item:{item_id}`) e bloqueio de saldo negativo com log de alerta.
- **Teste associado:** `PortalSecurityAuditPhase1Test::test_stock_deduction_is_idempotent_and_never_goes_negative`.

---

### 2.6 Notificações com Retentativas Efetivas, Backoff e Idempotência Concorrente
- **Arquivos:**
  - `app/Jobs/DispatchPortalExternalNotificationJob.php`
  - `app/Services/Portal/PortalNotificationService.php`
  - `config/queue.php`
- **Correções aplicadas (revisão):**
  - **Retentativa efetiva:** quando qualquer provedor externo falha (`$result->success === false`), `handle()` agora registra a falha em `NotificationLog` e **lança `RuntimeException`** para acionar o ciclo real de retentativas do Laravel Queue (`$tries = 3`, `$backoff = [15, 60, 180]`, encaminhando para `failed_jobs` após esgotamento).
  - **Idempotência sob execuções simultâneas e parciais:** cada canal executa sob `Cache::lock('portal-notif-channel:' . hash(...))` verificando `alreadySent()` antes de chamar o provedor; se WhatsApp foi entregue na tentativa 1 e E-mail falhou, a tentativa 2 reenvia **somente** o E-mail e nunca duplica o WhatsApp.
  - **Bug real corrigido no log de tentativas:** `notification_logs.sent_at` é `NOT NULL` e `notification_logs.idempotency_key` é `UNIQUE`; `logAttempt()` agora usa `NotificationLog::withoutBranch()->updateOrCreate(['idempotency_key' => ...], [... 'sent_at' => now()])`, evitando perda silenciosa de registros de falha e conflitos de chave única nas retentativas.
  - Em modo `sync`, `PortalNotificationService` encapsula o `dispatch()` em `try/catch` para não derrubar a resposta HTTP do tutor quando um provedor externo oscilar.
- **Testes associados:** `PortalSecurityDeepVerificationTest::test_notification_job_retries_on_partial_failure_without_duplicating_already_sent_channel` e `PortalSecurityAuditPhase1Test::test_portal_notifications_dispatch_external_channels_via_queue_job`.

---

### 2.7 Separação de Autenticação na API (`/api/v1/login`)
- **Arquivos:** `app/Http/Controllers/Api/AuthController.php`, `routes/api.php`
- **Correções aplicadas:** bloqueio HTTP 403 para contas exclusivamente `tutor` em `/api/v1/login` + `throttle:10,1` em `/api/v1/login` e `throttle:60,1` em `/api/payments/webhook/{gateway}`.
