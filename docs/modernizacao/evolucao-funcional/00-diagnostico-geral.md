# Diagnóstico Geral — Projeto de Evolução Funcional do Amigo Bicho (Etapa 0)

**Projeto:** Amigo Bicho — Plataforma de Gestão Veterinária (`osmair36/vetessence`)  
**Branch de trabalho:** `feature/evolution-functional-project`  
**HEAD da `main` / Commit-base:** `06740425da3379c299508b1d8ffecc3b61638dfb` (`0674042`, sincronizado com `origin/main`)  
**Versão atual:** `1.33.1`  
**Data da auditoria:** 2026-12-21  
**Escopo da Etapa 0:** exclusivamente auditoria técnica, levantamento de evidências e planejamento. Nenhum código funcional foi modificado.

---

## 1. Resumo Executivo

O Amigo Bicho já possui uma base arquitetural madura em **Laravel 13 + PHP 8.4 + Livewire 3 + AdminLTE 3.2 + Tailwind CSS + Spatie Permission 7**, composta por **123 Models, 147 Controllers, 99 Services, 36 componentes Livewire, 180 Migrations, 452 Views e 458 arquivos de teste**.

As modernizações recentes (Fases 1 a 7, `v1.31.0` a `v1.33.1`) consolidaram com elevado padrão de segurança e qualidade:
- Portal do Tutor com autenticação exclusiva por WhatsApp OTP e sessão persistente de 30 dias;
- Site institucional e Loja Pública com carrinho híbrido transacional/idempotente;
- Privacidade clínica por padrão (`shared_with_tutor NOT NULL DEFAULT 0`), isolamento multi-tutor e multi-filial;
- Webhooks de pagamento fail-closed com proteção anti-replay (`processed_payment_webhooks`);
- Concorrência real de agendamentos no Portal/Online (`slot_lock_key` + processos paralelos);
- PWA seguro sem cache de páginas privadas/clínicas (`public/sw.js`);
- Dashboard modernizado em tela única (`v1.33.0`) e navegação `Voltar` global (`v1.33.1`).

Por outro lado, a auditoria profunda do código-fonte revelou que **nenhuma das seis frentes operacionais deste projeto está completa**, havendo **32 sub-requisitos avaliados**:
- **0 Completos**
- **5 Parciais**
- **15 Precisam de Correção** (incluindo vulnerabilidades de manipulação de preço no PDV, pagamento `card` silenciosamente quebrado, recebimento de compra que não dá entrada em estoque, scanner inoperante por `@push('js')` sem `@stack('js')`, bypass de lock de agenda na recepção e edição de prontuário que pode apagar receitas estruturadas)
- **12 Ausentes** (caixa operacional por turno/operador, pagamento dividido, conta-corrente/ledger do tutor, CRM comercial, tabelas de preços/promoções/alçadas/reajuste em lote, etiquetas A4/térmica, inventário físico auditado, recursos compartilhados, lista de espera/encaixes, modelos SOAP configuráveis e governança editorial clínica)

---

## 2. O Que Já Está Pronto e Será Reaproveitado

1. **Faturamento e Pagamentos:** `Invoice`, `InvoiceItem` (com `origin`, `unit`, `pricing_mode`, `inventory_batch_id`, `inventory_container_id`), `PaymentService`, `PaymentGateway`, provedores (`MercadoPagoProvider`, `MultiplusCardProvider`, `GenericPixPspProvider`, `PixStaticProvider`), `PinPdvPollController`, `processed_payment_webhooks`, `NfeService` (`emitirNfce`, `cancelar`), `NfseService` (`emitir`, `cancelar`).
2. **Estoque Fracionado e FEFO:** `InventoryBatch`, `InventoryContainer`, `FractionalInventoryService` (`consume()` e `return()` com FEFO, validade pós-abertura, `lockForUpdate` e `idempotency_key`), `StockMovement`, `PurchaseOrder`, `Supplier` (`lead_time_days`), `NfeTransfer`, `ProductExpiryAlertService`.
3. **Catálogo e Convênios:** `Product` (`sku`, `barcode`, `sale_price`, `fractional_sale_price`), `Service`, `ServicePriceTier`, `Convenio` + `ConvenioSubscription` + `ConvenioCoverageRule`, `OnlineCatalogService` (padrão `pricing_snapshot`).
4. **Agenda e Concorrência no Portal:** `Appointment` (`slot_lock_key`), `StaffSchedule`, `StaffTimeOff`, `OnlineSlotReservation`, `VetAvailabilityService`, `PortalAppointmentService`, `OnlineReservationService`, `GroomingBoardController`, FullCalendar 6.
5. **Clínico e Comunicação:** `MedicalRecord` (`DigitalSignable`), `Prescription` + `PrescriptionItem` (multi-item + `buildPosologyText`), `DrugFormulary`, `DrugInteraction` + `DrugInteractionService`, `EmergencyProtocol`, `ClinicalReportTemplate`, `ZoonoticDisease`, `VaccineProtocol`, `WeightRecord`, `Tutor` (opt-in/opt-out LGPD), `NotificationLog`, `TutorNotification`, `ConsentLog`.
6. **Infraestrutura e Bibliotecas:** `BranchScope`/`BranchScoped`, `AuditLog`/`AuditObserver`/`Auditable`, `barryvdh/laravel-dompdf`, `endroid/qr-code`, `chart.js`, CI GitHub Actions com SQLite + MySQL 8.0 InnoDB.

---

## 3. Evidências Reais de Execução de Testes na Etapa 0 (Baseline)

Todos os comandos abaixo foram executados localmente em `2026-12-21` com PHP 8.4 em SQLite `:memory:`, sem alterar qualquer arquivo de código ou teste:

### 3.1. Suítes Modernas (`RefreshDatabase` — 6 arquivos representativos)
Comando:
```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test \
  tests/Feature/OnlineOrders/Stage1BaseFixesAndDynamicPixTest.php \
  tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php \
  tests/Unit/Services/FractionalInventoryServiceTest.php \
  tests/Feature/Portal/PortalSecurityDeepVerificationTest.php \
  tests/Feature/Services/PaymentServiceTest.php \
  tests/Feature/Public/PublicSiteAndStoreTest.php
```
Resultado real: **44 passed, 1 failed (506 assertions)** em 39,85s:
- `OnlineOrdersEndToEndTest`: **5/5 passed**
- `FractionalInventoryServiceTest`: **2/2 passed**
- `PortalSecurityDeepVerificationTest`: **9/9 passed** (incluindo processos paralelos reais, anti-replay, rollback da migration 170000 e isolamento por filial)
- `PaymentServiceTest`: **5/5 passed**
- `PublicSiteAndStoreTest`: **20/20 passed**
- `Stage1BaseFixesAndDynamicPixTest`: **3/4 passed, 1 failed** — falha em `L287`: teste anterior à Fase 1 envia webhook PIX sem cabeçalho `X-Webhook-Timestamp` esperando HTTP `200`, enquanto o provedor hardened da Fase 1 rejeita fail-closed com HTTP `401`.

### 3.2. Suítes Legadas (`ModuleTestCase` — 17 arquivos das 6 frentes)
Comando: execução de `InvoiceControllerTest`, `CalculateCommissionOnPaidTest`, `TutorControllerTest`, `TutorNotificationPreferencesTest`, `ServicePriceTierTest`, `ConvenioServiceTest`, `StockDeductionServiceTest`, `StockForecastServiceTest`, `StockTransferTest`, `PurchaseOrderTest`, `StaffScheduleControllerTest`, `DrugFormularyTest`, `DrugInteractionServiceTest`, `EmergencyProtocolTest`, `WeightRecordControllerTest`, além de `PaymentServiceTest` e `PortalAppointmentsTest`.  
Resultado real: **13 passed** (`PaymentServiceTest` 5/5 + `PortalAppointmentsTest` 8/8, que usam `RefreshDatabase`) e **78 failed** por `SQLSTATE[HY000]: General error: 1 no such table: roles`.  
**Causa raiz comprovada:** `tests/ModuleTestCase.php` usa `DatabaseTransactions` (não `RefreshDatabase`), assumindo um banco pré-migrado externamente — incompatível com SQLite `:memory:`. Todos os novos testes das Etapas 1 a 6 usarão `RefreshDatabase` para execução 100% reproduzível em SQLite e MySQL 8.0 no CI.

---

## 4. Principais Descobertas de Divergência entre Documentação e Código

| Item Documentado nos Manuais | Realidade Comprovada no Código |
|---|---|
| Manual indica "Scanner" no módulo 08 | `scanner.blade.php` usa `@push('js')`, mas o layout `adminlte.blade.php` só tem `@stack('scripts')`; JS nunca executa e `?barcode=` é ignorado. |
| Manual indica "Preços por espécie e porte" (`ServicePriceTier`) | `ServiceController::create/edit` redirecionam para modal Livewire `ServiceForm`, que não possui campos de tiers. |
| Manual indica "Comissões" e "Conciliação bancária" no módulo 09 | `CommissionController`, `BankAccountController` e `BankReconciliationController` existem, mas **não têm rotas em `routes/web.php`**; `CalculateCommissionOnPaid` ignora PDV e não filtra `commissionable_id`. |
| Manual indica "Recebimento de Pedido de Compra" no módulo 08 | `PurchaseOrderController::receive()` marca como recebido, mas **não incrementa estoque nem cria `StockMovement`/`InventoryBatch`**. |
| Manual indica "Controle de Peso" com gráfico | `WeightRecordController::index()` nunca envia `$pet` à view, mantendo o gráfico Chart.js sempre oculto. |
| Manual indica "Interações Medicamentosas" | `DrugInteractionService` existe e funciona, mas nunca é chamado na tela de prescrição ou prontuário. |

---

## 5. O Que NÃO Deve Ser Alterado

1. Fluxo de login OTP WhatsApp e sessão de 30 dias do Portal do Tutor.
2. Privacidade clínica `shared_with_tutor NOT NULL DEFAULT 0` e auditoria de publicação.
3. Isolamento multi-tutor (Policies) e multi-filial (`BranchScope`).
4. Webhooks fail-closed + anti-replay (`processed_payment_webhooks`).
5. Política de cache da PWA (`public/sw.js` e `PortalNoStoreHeaders`).
6. Layout do Dashboard modernizado (`v1.33.0`), Sidebar 3D (`sidebar-3d.css`) e navegação `Voltar` / botão 3D exclusivo do Dashboard (`v1.33.1`).
7. Branch `main`, produção, transações financeiras reais e disparos reais de WhatsApp.

---

## 6. Ordem Recomendada e Complexidade Relativa

| Ordem | Etapa | Complexidade Relativa | Justificativa da Ordem |
|---:|---|---|---|
| 1 | **Etapa 1 — Frente de Caixa Expressa e PDV** | **Alta (5/5)** | Corrige vulnerabilidades críticas já expostas (`PdvController` tampering de preço, bug `card`, hard delete de faturas, `paid_at` DATE, comissões), cria `invoice_payments` e `cash_sessions`/`cash_movements` que servem de fundação financeira para as Etapas 2 e 3. |
| 2 | **Etapa 2 — CRM e Conta-Corrente do Tutor** | **Média-Alta (4/5)** | Consome diretamente `invoice_payments` e `cash_sessions` da Etapa 1; adiciona ledger imutável (`tutor_account_entries`), pagamento com crédito no PDV, extrato consolidado, indicadores CRM e corrige o bug LGPD de opt-out em `TutorForm`. |
| 3 | **Etapa 3 — Políticas Comerciais e Gestão de Preços** | **Alta (5/5)** | Consolida `PricingService` único sobre PDV (Etapa 1), grupos/CRM (Etapa 2), convênios, catálogo público e Portal do Tutor, eliminando divergências de preço entre canais. |
| 4 | **Etapa 4 — Estoque Operacional, Etiquetas e Scanner** | **Alta (5/5)** | Conserta recebimento de compras, ajuste e `StockForecastService`, repara e unifica o Scanner plugando-o no PDV (Etapa 1) e no recebimento/inventário, e cria Etiquetas (A4/térmica) e Inventário Físico auditado. |
| 5 | **Etapa 5 — Agenda Consolidada da Equipe e Recursos** | **Alta (5/5)** | Unifica o motor de concorrência do Portal para toda a clínica (corrigindo `StaffScheduleObserver` e vazamento de `slot_lock_key`), adiciona recursos compartilhados, lista de espera/encaixes e painel operacional. |
| 6 | **Etapa 6 — Biblioteca Clínica e Farmacológica** | **Alta (5/5)** | Adiciona governança editorial clínica, biblioteca unificada, modelos SOAP, integra farmacologia + interações em tempo real à prescrição/prontuário (corrigindo perda de receitas no `MedicalRecordForm`) e ativa evolução de peso com gráficos/alertas. |
| 7 | **Regressão Integrada Final** | **Média (3/5)** | Valida fluxos combinados entre todas as 6 frentes em SQLite, MySQL 8.0 InnoDB (CI) e Playwright, além da revisão integral de manuais e critérios de aceite. |
