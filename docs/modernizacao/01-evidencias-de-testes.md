# Fase 1 — Evidências Reais de Testes Executados

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/audit-security-corrections`  
**Ambiente de execução:** PHP `8.4.27` (`installer/runtime/php/php.exe`), PHPUnit `11.5.55`, SQLite `:memory:` (testes automatizados) e SQLite temporário isolado (reversibilidade de migration)  
**Data:** 15/12/2026

---

## 1. Execução da Suíte Completa de Segurança, Portal, Exames, Pagamentos e Pedidos Online

### Comando exato executado
```powershell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit `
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

................................................................. 65 / 81 ( 80%)
................                                                  81 / 81 (100%)

Time: 00:55.153, Memory: 52.00 MB

OK, but there were issues!
Tests: 81, Assertions: 796, PHPUnit Deprecations: 1.
```

> **Observação sobre deprecations:** os avisos de deprecation exibidos durante o teste são exclusivamente de dependências de terceiros em `vendor/` (`endroid/qr-code`, `bacon/bacon-qr-code`, `simplesoftwareio/simple-qrcode`) em PHP 8.4 e 1 deprecation do próprio PHPUnit; **0 falhas e 0 erros**.

### Cobertura por arquivo de teste
| Arquivo de Teste | Foco Validado | Resultado |
|---|---|---|
| `tests/Feature/Portal/PortalSecurityAuditPhase1Test.php` (novo) | Privacidade default `false` e bloqueio de `NULL`, publicação auditada por profissional, `Exam` legado privado, bloqueio de `PetExamResult`/`PetExamAttachment` soft-deleted, IDOR cross-tutor em 12 recursos, concorrência DB `slot_lock_key` (agendamento + reserva online), idempotência/estoque não negativo em `DeductStockOnPaid`, bloqueio de bypass GET `?payment_id=` e webhook simulado Mercado Pago + HMAC, envio via `DispatchPortalExternalNotificationJob`, bloqueio de senha para tutor em `/api/v1/login` | **8/8 OK** |
| `tests/Feature/Portal/PortalConsolidationTest.php` | Dashboard unificado, perfil/proteção de CPF, sessões ativas/revogação, troca segura de WhatsApp com OTP, remoção de legado | **6/6 OK** |
| `tests/Feature/Portal/PortalNotificationsTest.php` | Central de notificações, leitura individual/em lote, isolamento, preferências LGPD | **4/4 OK** |
| `tests/Feature/Portal/PortalStoreOrdersTest.php` | Catálogo, carrinho persistente, recálculo server-side, checkout PIX, pedidos | **5/5 OK** |
| `tests/Feature/Portal/PortalAppointmentsTest.php` | Disponibilidade real, agendamento, confirmação, reagendamento, cancelamento | **6/6 OK** |
| `tests/Feature/Portal/PortalHealthTest.php` | Linha do tempo de saúde, vacinas, exames PDF, receitas e certificados | **5/5 OK** |
| `tests/Feature/Portal/PortalPetsTest.php` | Cadastro, edição controlada, foto privada, duplicidade, revisão admin | **11/11 OK** |
| `tests/Feature/Portal/PortalExamsTest.php` | Exames publicados por tutor (atualizado para nova política privada por padrão) | **1/1 OK** |
| `tests/Feature/Portal/PortalMedicalRecordsTest.php` | Prontuários publicados por tutor + bloqueio 404 (atualizado para política privada) | **3/3 OK** |
| `tests/Feature/Portal/PortalPrescriptionsTest.php` | Receitas publicadas por tutor (atualizado para política privada) | **1/1 OK** |
| `tests/Feature/Modules/PortalAuthTest.php` | 18 cenários de OTP, rate limit, atomicidade, sessão 30d absoluta, isolamento de guards | **18/18 OK** |
| `tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php` | Fluxo completo Pedidos Online WhatsApp, entrega Opção A, PIX dinâmico, reserva 30 min | **5/5 OK** |
| `tests/Feature/PetExamResultsPdfTest.php` | Upload PDF privado, versionamento, substituição, arquivamento, auditoria admin | **4/4 OK** |
| `tests/Feature/Services/PaymentServiceTest.php` | Gateways ativos, rejeição de webhook Mercado Pago não autenticado, confirmação HMAC PIX dinâmico idempotente | **4/4 OK** |
| **TOTAL** | **14 suítes executadas** | **81/81 OK (796 asserções)** |

---

## 2. Verificação de Reversibilidade da Migration da Fase 1

### Comando exato executado (banco temporário isolado — sem tocar no `database/database.sqlite` local)
```powershell
$tmp = '<scratch>\audit_phase1_test.sqlite'
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=$tmp
.\installer\runtime\php\php.exe artisan migrate --force
.\installer\runtime\php\php.exe artisan migrate:rollback --step=1 --force
.\installer\runtime\php\php.exe artisan migrate --force
Remove-Item -Force $tmp
```

### Resultado real obtido
```text
INFO  Running migrations.
  2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks ... 425.55ms DONE

INFO  Rolling back migrations.
  2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks ... 382.01ms DONE

INFO  Running migrations.
  2026_12_15_170000_enforce_private_by_default_clinical_publication_and_slot_locks ... 459.78ms DONE
```

---

## 3. Verificação Estática de Ausência de `withoutGlobalScopes()` no Portal e Policies

### Comando executado
```powershell
Select-String -Path 'app\Http\Controllers\Portal\*.php','app\Services\Portal\*.php','app\Policies\*.php' -Pattern 'withoutGlobalScopes'
```

### Resultado
- **0 chamadas ativas** de `withoutGlobalScopes()` em `app/Http/Controllers/Portal/`, `app/Services/Portal/` e `app/Policies/` (apenas 1 comentário explicativo em `PetExamAttachmentPolicy.php` justificando o uso obrigatório de `withoutBranch()`).
