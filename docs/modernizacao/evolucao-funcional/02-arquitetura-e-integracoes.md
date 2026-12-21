# Arquitetura Atual e Estratégia de Integração Sem Duplicação (Etapa 0)

**Projeto:** Amigo Bicho (`osmair36/vetessence`)  
**Branch:** `feature/evolution-functional-project` | **Base:** `0674042` (`v1.33.1`)  
**Data:** 2026-12-21  

---

## 1. Arquitetura Real Confirmada

| Camada | Implementação Atual Verificada |
|---|---|
| **Backend** | Laravel `^13.0` (`composer.json`), PHP 8.4 |
| **Frontend Admin** | AdminLTE `^3.2` (Bootstrap 4), Livewire `^3.0` (36 componentes), Alpine.js `^3.15`, FullCalendar `^6.1.20`, Chart.js `^4.5.1`, TinyMCE, TomSelect, SweetAlert2 |
| **Frontend Público / Portal** | Tailwind CSS (`portal-tailwind.css`), Design System próprio (`public/css/amigobicho-design-system.css`), PWA (`public/sw.js` com política estrita no-store para áreas privadas) |
| **Banco de Dados** | SQLite (dev/testes e instalador desktop Windows) + MySQL 8.0 InnoDB (homologação CI e produção multiusuário). Total atual: **180 migrations**. |
| **Autenticação** | Guard `web` (`users`, funcionários/admin) + Guard `tutor` (`tutors`, exclusivamente OTP WhatsApp, sessão persistente de 30 dias) |
| **Autorização** | Spatie Laravel Permission `^7.0`, Gates em `AppServiceProvider::registerGates()` (com `Gate::before` para `super-admin`/`admin`), 11 Policies em `AuthServiceProvider` |
| **Multi-filial** | `BranchContext` + `SetBranchContext` middleware + Global Scope `BranchScope` / trait `BranchScoped` |
| **Auditoria & LGPD** | `AuditLog` + `AuditObserver` (`ObserverServiceProvider`) + `Auditable`, `ConsentLog` + `ConsentLoggable`, `DigitalSignable`, `RetentionProtected` |
| **Documentos & QR** | `barryvdh/laravel-dompdf` `^3.0`, `endroid/qr-code` `^6.0` |
| **Dimensão do Código** | 123 Models, 147 Controllers, 99 Services, 36 Livewire, 180 Migrations, 452 Views, 458 arquivos de teste |

---

## 2. Princípio de Zero Duplicação — Mapeamento de Reaproveitamento por Frente

### Frente 1 — PDV e Caixa
- **Fonte oficial de vendas:** `invoices` + `invoice_items` (NÃO criar tabela `sales`/`pdv_orders` paralela!). Usar `invoices.origin = 'pdv'` já existente.
- **Fonte oficial de pagamentos:** evoluir `invoices` adicionando tabela filha **`invoice_payments`** (1:N com `invoices`) para suportar pagamento dividido/misto, parcelamento, bandeira/NSU, troco e conciliação por método/gateway, mantendo `invoices.payment_method` sincronizado (ex.: método único ou `'mixed'`) para 100% de retrocompatibilidade com relatórios e Portal.
- **Fonte oficial de caixa físico/turno:** criar **`cash_registers`**, **`cash_sessions`** e **`cash_movements`** (inexistentes hoje; não confundir com `bank_accounts`/`bank_transactions`, que representam contas bancárias e conciliação OFX/extrato — `cash_movements` poderá registrar depósito/transferência para `bank_accounts` quando aplicável).
- **Fonte oficial de estoque, comissões e fiscal:** continuar usando `InvoicePaid` + `DeductStockOnPaid` + `FractionalInventoryService` (`consume()` e `return()`) + `CalculateCommissionOnPaid` (corrigido) + `NfeService`/`NfseService`.
- **Justificativa para novas tabelas na Etapa 1:**
  - `invoice_payments`: `invoices.payment_method` é coluna escalar única e `invoices.paid_at` é `DATE`; impossível registrar pagamento dividido (ex.: PIX + Dinheiro + Cartão), parcelamento ou estorno parcial sem tabela filha.
  - `cash_registers`, `cash_sessions`, `cash_movements`: não existe nenhuma estrutura de caixa por operador/turno no banco atual; necessário para abertura, sangria, suprimento, fechamento, divergência e auditoria por filial.
  - `invoice_refunds` / `invoice_refund_items` (ou estornos estruturados vinculados a `invoice_payments` e `cash_movements`): necessário para estorno/devolução preservando imutabilidade histórica (eliminando hard delete de faturas).

### Frente 2 — CRM e Conta-Corrente do Tutor
- **Fonte oficial de tutores e faturas:** `tutors`, `pets`, `invoices`, `invoice_items`, `invoice_payments`, `appointments`, `notification_logs`, `tutor_notifications`, `consent_logs`.
- **Justificativa para novas tabelas na Etapa 2:**
  - `tutor_account_entries` (ledger imutável da conta-corrente): não existe nenhum controle de crédito antecipado, débito autorizado, uso de crédito ou ajuste compensatório; saldo será **sempre derivado/reconciliável** a partir dos lançamentos (nunca coluna editável isolada), com `idempotency_key` e lock transacional.
  - `tutor_contacts` (interações comerciais CRM): `notification_logs` guarda apenas disparos técnicos de notificação e `vaccination_reminders` é clínico/preventivo; `tutor_contacts` separa registros comerciais (ligação, balcão, orçamento, follow-up) sem misturar dados clínicos.
  - `crm_segments` (opcional/configurável para segmentação comercial sem dados clínicos).

### Frente 3 — Políticas Comerciais e Preços
- **Fonte oficial a reaproveitar:** `Product` (`sale_price`, `fractional_sale_price`), `Service` (`price`), `ServicePriceTier` (espécie/porte), `Convenio` + `ConvenioSubscription` + `ConvenioCoverageRule`, `OnlineOrderItem.pricing_snapshot`.
- **Serviço central único:** `App\Services\Pricing\PricingService` (substituindo cálculos dispersos em `PdvController`, `InvoiceController`, `OnlineCatalogService`, `GenerateInvoiceFromAppointment` e `AutoInvoicesEntity`, mantendo `OnlineCatalogService` como façade delegada para retrocompatibilidade).
- **Ordem única de precedência (proposta a detalhar na Etapa 3):**
  1. Preço promocional ativo (respeitando vigência, canal, filial e regra de não-empilhamento/exclusividade)
  2. Tabela de preço nomeada específica (Convênio > Grupo de Clientes > Filial > Geral), filtrando por espécie/porte/quantidade e vigência
  3. Regra de `ServicePriceTier` (espécie + porte > espécie) ou preço fracionado (`fractional_sale_price`)
  4. Preço padrão do catálogo (`Product.sale_price` / `Service.price`)
  5. Aplicação de desconto por quantidade/categoria/convênio (respeitando compatibilidade e teto por perfil; acima do teto exige autorização auditada)
- **Justificativa para novas tabelas na Etapa 3:** `price_tables`, `price_table_items`, `commercial_promotions` (ou `discount_rules`), `customer_groups`, `price_histories`, `discount_authorizations` — nenhuma dessas entidades existe hoje no schema.

### Frente 4 — Estoque Operacional, Etiquetas e Scanner
- **Fonte oficial a reaproveitar:** `products`, `inventory_batches`, `inventory_containers`, `stock_movements`, `FractionalInventoryService`, `PurchaseOrder`/`PurchaseOrderItem`, `Supplier`, `ProductExpiryAlertService`, `StockForecastService` (corrigido), `NfeTransfer`, `endroid/qr-code`, `barryvdh/laravel-dompdf`.
- **Evolução sem duplicação:**
  - `InventoryReconciliation` já existe para itens individuais; evoluir com tabela de cabeçalho de sessão **`inventory_counts`** + itens **`inventory_count_items`** (ou FK `inventory_count_id` em `inventory_reconciliations`) para suportar inventário total/parcial por filial/categoria, conferência e aprovação gerando `stock_movements` oficiais.
  - **`label_print_logs`**: tabela de auditoria de impressões/reimpressões de etiquetas (produto, lote, recipiente fracionado, modelo A4/térmica, cópias, operador, filial).
  - **`StockController` / `PurchaseOrderController`**: unificar entradas para sempre criar/atualizar `inventory_batches` + `stock_movements` (com `branch_id` e validade/lote).

### Frente 5 — Agenda Consolidada e Recursos
- **Fonte oficial a reaproveitar:** `appointments` (`slot_lock_key`), `appointment_services`, `staff_schedules`, `staff_time_off`, `online_slot_reservations`, `VetAvailabilityService`, `PortalAppointmentService`, `OnlineReservationService`, `GroomingBoardController`, FullCalendar 6.
- **Serviço central único:** `App\Services\Scheduling\AppointmentBookingService` consolidando a lógica de lock transacional (cache lock + `lockForUpdate` + sobreposição parcial + `slot_lock_key`) para **todos os canais** (Recepção Web, Livewire, API, Portal do Tutor, Loja Online e Recorrência).
- **Justificativa para novas tabelas na Etapa 5:**
  - `clinic_resources` (salas, consultórios, equipamentos, mesas de banho/tosa por filial) + `resource_blocks` + `appointment_resource_locks` (ou `resource_id` + `resource_slot_lock_key` em `appointments` / tabela pivô `appointment_resources` com lock por intervalo) — `appointments.room` é apenas texto livre não validado.
  - `appointment_waitlists` (lista de espera com prioridade, motivo, status, notificação e vínculo com agendamento efetivado).
  - Colunas aditivas em `appointments`: `checked_in_at`, `started_at`, `completed_at`, `resource_id`, `is_overbooking`/`is_fit_in`, `fit_in_reason`; especialidades em `users` (`specialties` JSON ou tabela `user_specialties`).

### Frente 6 — Biblioteca Clínica e Farmacológica
- **Fonte oficial a reaproveitar:** `medical_records`, `prescriptions`, `prescription_items`, `drug_formulary`, `drug_interactions`, `DrugInteractionService`, `emergency_protocols`, `clinical_report_templates`, `zoonotic_diseases`, `vaccine_protocols`, `weight_records`, `diet_plans`, `consent_templates`.
- **Evolução sem duplicação:**
  - **Governança transversal:** adicionar colunas de governança (`editorial_status`, `version`, `bibliographic_source`, `technical_responsible_id`, `reviewed_by`, `reviewed_at`, `approved_by`, `approved_at`) + tabela de histórico **`clinical_content_revisions`** (polimórfica) compartilhada por `drug_formulary`, `drug_interactions`, `emergency_protocols`, `clinical_report_templates`, `clinical_library_entries` e `attendance_templates`.
  - **Biblioteca clínica e modelos SOAP:** criar `clinical_library_entries` (patologias/condições clínicas com espécie, especialidade, sinais, exames sugeridos, protocolos, tratamentos e orientações) e evoluir `clinical_report_templates` (ou criar `attendance_templates` SOAP configuráveis por especialidade) integrados diretamente no `MedicalRecordForm`.
  - **Farmacologia e peso:** expandir `drug_formulary` (faixa min/max, unidade, frequência, duração, contraindicações, alertas de espécie/fisiologia) e `weight_records` (`context`, `medical_record_id`, `appointment_id`, `variation_kg`, `variation_percent`, `alert_level`), sem criar segundo prontuário ou segunda prescrição.

---

## 3. Fluxo Integrado Entre Módulos (Visão Alvo)

```mermaid
flowchart LR
    P["Etapa 3: PricingService\n(Regras, Tabelas, Convênio, Promoções)"]
    E["Etapa 4: Estoque Operacional\n(Scanner, Lotes FEFO, Etiquetas, Inventário)"]
    PDV["Etapa 1: PDV Expresso & Caixa\n(Invoices + InvoicePayments + CashSessions)"]
    CRM["Etapa 2: CRM & Conta-Corrente\n(TutorAccountEntries + Extrato + Indicadores)"]
    AG["Etapa 5: Agenda Consolidada\n(Profissionais + Recursos + Waitlist + Locks)"]
    CL["Etapa 6: Biblioteca Clínica & Farmacologia\n(SOAP + Bulário + Interações + Peso + Governança)"]
    PT["Portal do Tutor & Loja Pública\n(OTP 30d + PWA + Privacidade Clínica)"]

    P --> PDV
    P --> PT
    E --> PDV
    PDV --> CRM
    CRM --> PDV
    AG --> PDV
    AG --> PT
    CL --> AG
    CL --> E
    CL -. "Somente se shared_with_tutor=1" .-> PT
```

---

## 4. Fronteiras Invioláveis (O que NÃO deve ser alterado)
1. **Autenticação OTP do Portal do Tutor e sessão de 30 dias** (`PortalAuthController`, `portal` guard).
2. **Privacidade clínica padrão privado** (`shared_with_tutor NOT NULL DEFAULT 0` em `medical_records`, `prescriptions`, `health_certificates`, `exams`, `pet_exam_results` e `PortalPublicationController`).
3. **Isolamento multi-tutor e multi-filial** (Policies + `BranchScope`).
4. **Webhooks fail-closed e anti-replay** (`PaymentService::processWebhook`, `processed_payment_webhooks`, `GenericPixPspProvider`, `MercadoPagoProvider`).
5. **Política de cache segura da PWA** (`public/sw.js` sem cache de HTML autenticado/CSRF/clínico, `PortalNoStoreHeaders`).
6. **Layout de tela única do Dashboard (`v1.33.0`) e navegação `Voltar` / botão 3D exclusivo do Dashboard (`v1.33.1`)**.
7. **Menu lateral AdminLTE 3D (`sidebar-3d.css`)**.
