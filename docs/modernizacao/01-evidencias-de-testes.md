# Fase 1 — Evidências Reais de Testes Executados (Consolidado)

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/audit-security-corrections`  
**Ambiente:** PHP `8.4.27` (`installer/runtime/php/php.exe`), PHPUnit `11.5.55`, SQLite `:memory:` + SQLite físico em modo WAL com cache `file` para testes reais de concorrência multiprocesso  
**Data:** 15/12/2026

---

## 1. Execução da Suíte Consolidada (15 Arquivos — 90 Testes)

### Comando exato executado
```powershell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit `
  tests/Feature/Portal/PortalSecurityDeepVerificationTest.php `
  tests/Feature/Portal/PortalSecurityAuditPhase1Test.php `
  tests/Feature/Portal/PortalConsolidationTest.php `
  tests/Feature/Portal/PortalNotificationsTest.php `
  tests/Feature/Portal/PortalStoreOrdersTest.php `
  tests/Feature/Portal/PortalAppointmentsTest.php `
  tests/Feature/Portal/PortalHealthTest.php `
  tests/Feature/Portal/PortalPetsTest.php `
  tests/Feature/Portal/PortalExamsTest.php `
  tests/Feature/Portal/PortalMedicalRecordsTest.php `
  tests/Feature/Portal/PortalPrescriptionsTest.php `
  tests/Feature/Modules/PortalAuthTest.php `
  tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php `
  tests/Feature/PetExamResultsPdfTest.php `
  tests/Feature/Services/PaymentServiceTest.php
```

### Resultado real obtido
```text
PHPUnit 11.5.55 by Sebastian Bergmann and contributors.
Runtime:       PHP 8.4.27
Configuration: C:\Amigo Bicho\phpunit.xml

................................................................. 65 / 90 ( 72%)
.........................                                         90 / 90 (100%)

Time: 01:16.952, Memory: 52.00 MB

OK, but there were issues!
Tests: 90, Assertions: 939, PHPUnit Deprecations: 1.
```

### Detalhamento por suíte
| Arquivo de Teste | Cenários Validados | Resultado |
|---|---|---|
| `tests/Feature/Portal/PortalSecurityDeepVerificationTest.php` **(ampliado — revisão PR #2)** | 1) **Concorrência real com 2 processos PHP paralelos (`proc_open`)** em SQLite físico WAL + cache `file`: mesmo horário (`10:00 vs 10:00`), sobreposição parcial (`14:00 vs 14:15`) e reagendamento concorrente (`16:00 vs 16:00`); 2) Conflito mútuo entre agendamento do portal e reserva de serviço online; 3) Webhooks **fail-closed** sem `webhook_secret` (401), anti-replay > 300s em Mercado Pago e PIX PSP, spoofing cross-gateway e divergência de valor; 4) **Anti-replay criptográfico no `GenericPixPspProvider`**: assinatura válida vinculada ao timestamp (200), inválida (401), timestamp ausente/expirado/adulterado (401), replay com/sem `X-Webhook-Event-Id` (401) e gateway desabilitado/mTLS-only (401); 5) **Consistência transacional e retentativa segura em falha transitória** (`Invoice` direta e `OnlineOrder` + estoque): falha simulada após autenticação e antes do commit financeiro faz rollback conjunto da fatura/pedido/estoque e de `processed_payment_webhooks`, permitindo retry seguro do mesmo evento (200) e bloqueando replay após conclusão (401); 6) **Integridade `NOT NULL DEFAULT 0` no banco** nas 5 tabelas clínicas (`PRAGMA table_info`, `INSERT` SQL direto e `QueryException` em `UPDATE NULL`); 7) **Prova de criação exclusiva de `exams.shared_with_tutor` pela migration `2026_12_15_170000`** (via `Migrator` isolado antes de `170000` → `up()` → `down()`, confirmando ausência prévia em `exams`, remoção limpa em `down()`, preservação de `notnull=1 dflt='0'` nas demais 4 tabelas e bloqueio fail-closed em `ExamPolicy`); 8) Retry/backoff efetivo do `DispatchPortalExternalNotificationJob` sem duplicar canal já entregue; 9) Isolamento estrito entre unidades e permissões granulares em `PortalPublicationController` e `PetExamResultController` | **9/9 OK** |
| `tests/Feature/Portal/PortalSecurityAuditPhase1Test.php` | Privacidade default `false` e bloqueio de `NULL`, publicação auditada, `Exam` legado privado, bloqueio de `PetExamResult`/`PetExamAttachment` soft-deleted, IDOR cross-tutor em 12 recursos, `slot_lock_key` único no banco, idempotência/estoque não negativo em `DeductStockOnPaid`, bloqueio de bypass GET `?payment_id=` e webhook simulado Mercado Pago, enfileiramento de notificações, bloqueio de senha para tutor em `/api/v1/login` | **8/8 OK** |
| `tests/Feature/Portal/PortalConsolidationTest.php` | Dashboard unificado, perfil/CPF protegido, sessões ativas/revogação, troca de WhatsApp com OTP, remoção de legado | **6/6 OK** |
| `tests/Feature/Portal/PortalNotificationsTest.php` | Central de notificações, leitura individual/lote, isolamento, preferências LGPD | **4/4 OK** |
| `tests/Feature/Portal/PortalStoreOrdersTest.php` | Catálogo, carrinho persistente, recálculo server-side, checkout PIX, pedidos | **5/5 OK** |
| `tests/Feature/Portal/PortalAppointmentsTest.php` | Disponibilidade real, agendamento, confirmação, reagendamento, cancelamento | **6/6 OK** |
| `tests/Feature/Portal/PortalHealthTest.php` | Linha do tempo de saúde, vacinas, exames PDF, receitas e certificados | **5/5 OK** |
| `tests/Feature/Portal/PortalPetsTest.php` | Cadastro, edição controlada, foto privada, duplicidade, revisão admin | **11/11 OK** |
| `tests/Feature/Portal/PortalExamsTest.php` | Exames publicados por tutor | **1/1 OK** |
| `tests/Feature/Portal/PortalMedicalRecordsTest.php` | Prontuários publicados por tutor + 404 cross-tutor | **3/3 OK** |
| `tests/Feature/Portal/PortalPrescriptionsTest.php` | Receitas publicadas por tutor | **1/1 OK** |
| `tests/Feature/Modules/PortalAuthTest.php` | 18 cenários de OTP, rate limit, atomicidade, sessão 30d absoluta, isolamento de guards | **18/18 OK** |
| `tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php` | Fluxo completo Pedidos Online WhatsApp, entrega Opção A, PIX dinâmico com HMAC+timestamp, rejeição de replay exato (401) e idempotência para evento distinto (200) | **5/5 OK** |
| `tests/Feature/PetExamResultsPdfTest.php` | Upload PDF privado, versionamento, substituição, arquivamento, auditoria admin | **4/4 OK** |
| `tests/Feature/Services/PaymentServiceTest.php` | Gateways ativos, rejeição fail-closed de Mercado Pago sem secret/credenciais, confirmação HMAC+timestamp PIX dinâmico, rejeição de replay exato e idempotência para evento distinto | **4/4 OK** |
| **TOTAL EXECUTADO** | **15 suítes** | **90/90 OK (939 asserções)** |

---

## 2. Bugs Reais Descobertos e Corrigidos Durante os Testes Aprofundados

1. **`OnlineScheduleService::getVetServiceSlots()` (linha 134):** `if (empty($slot['available']))` descartava todos os horários disponíveis retornados por `VetAvailabilityService::getSlotsForVet()` (que não inclui chave `available`), fazendo o serviço online cair em reserva genérica sem `professional_id` — corrigido.
2. **`DispatchPortalExternalNotificationJob::logAttempt()`:** `notification_logs.sent_at` é `NOT NULL` e `notification_logs.idempotency_key` é `UNIQUE`; gravar `sent_at = null` em falha ou `create()` duplicado em retentativa causava erro silencioso de SQL — corrigido com `updateOrCreate(['idempotency_key' => ...])` e `sent_at = now()`.
3. **`VetAvailabilityService::getVetAppointments()`:** ainda usava `withoutGlobalScopes()` — substituído por `withoutBranch()`.

---

## 3. Verificação das Migrations, `PRAGMA table_info` e Rollback Estrutural

- **Executado em SQLite temporário isolado** (sem tocar em `database/database.sqlite`):
  - `migrate --force` → `2026_12_15_170000` (`489.17ms DONE`) + `2026_12_15_170100` (`25.57ms DONE`).
  - **Inspeção `PRAGMA table_info` após `up()`:**
    - `medical_records.shared_with_tutor: notnull=1 dflt='0'`
    - `prescriptions.shared_with_tutor: notnull=1 dflt='0'`
    - `health_certificates.shared_with_tutor: notnull=1 dflt='0'`
    - `pet_exam_results.shared_with_tutor: notnull=1 dflt='0'`
    - `exams.shared_with_tutor: notnull=1 dflt='0'`
    - `processed_payment_webhooks=processed_payment_webhooks`
  - `migrate:rollback --step=2 --force` → `2026_12_15_170100` (`21.51ms DONE`) + `2026_12_15_170000` (`369.28ms DONE`).
  - **Inspeção `PRAGMA table_info` após rollback:**
    - `medical_records.shared_with_tutor: notnull=1 dflt='0'` (privacidade preservada!)
    - `prescriptions.shared_with_tutor: notnull=1 dflt='0'` (privacidade preservada!)
    - `health_certificates.shared_with_tutor: notnull=1 dflt='0'` (privacidade preservada!)
    - `pet_exam_results.shared_with_tutor: notnull=1 dflt='0'` (privacidade preservada!)
    - `exams.shared_with_tutor: ABSENT` (coluna aditiva removida)
    - `processed_payment_webhooks=DROPPED` (tabela aditiva removida)
  - Reaplicação `migrate --force` → `2026_12_15_170000` (`508.24ms DONE`) + `2026_12_15_170100` (`22.84ms DONE`), restaurando `notnull=1 dflt='0'` nas 5 tabelas e recriando `processed_payment_webhooks`.

---

## 4. Verificação Estática de `withoutGlobalScopes()` no Portal e Serviços Críticos

- `Select-String -Path 'app\Http\Controllers\Portal\*.php','app\Services\Portal\*.php','app\Policies\*.php','app\Services\VetAvailabilityService.php' -Pattern 'withoutGlobalScopes'`: **0 chamadas ativas** (apenas 1 comentário explicativo em `PetExamAttachmentPolicy.php`).
