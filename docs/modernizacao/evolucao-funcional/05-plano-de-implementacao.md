# Plano de Implementação Progressiva — Etapas 1 a 6 (Etapa 0)

**Projeto:** Amigo Bicho (`osmair36/vetessence`)  
**Branch:** `feature/evolution-functional-project` | **Base:** `0674042` (`v1.33.1`)  
**Regra de Governança:** cada etapa será implementada, testada (SQLite + MySQL 8 CI), documentada e submetida à aprovação humana **antes** do início da etapa seguinte.

---

## 1. Visão Geral das 6 Etapas + Regressão Final

| Etapa | Escopo Principal | Novas Tabelas Justificadas | Critério Principal de Aceite |
|---|---|---|---|
| **Etapa 1** | Frente de Caixa Expressa e PDV | `cash_registers`, `cash_sessions`, `cash_movements`, `invoice_payments`, `invoice_refunds`, `invoice_refund_items` (+ `invoices.paid_at` datetime, `idempotency_key`, `cash_session_id`) | Fluxo completo balcão + caixa (abertura/sangria/suprimento/fechamento/divergência) + pagamento dividido/parcelado + recálculo server-side + estorno/devolução imutável + comissões corrigidas + 0 duplicidade. |
| **Etapa 2** | CRM e Conta-Corrente do Tutor | `tutor_account_entries`, `tutor_contacts`, `crm_segments` | Extrato consolidado com filtros na ficha do tutor + saldo 100% derivado de ledger atômico + uso de crédito no PDV + indicadores CRM sem dados clínicos + correção opt-out LGPD em `TutorForm`. |
| **Etapa 3** | Políticas Comerciais e Gestão de Preços | `price_tables`, `price_table_items`, `commercial_promotions`, `customer_groups`, `price_histories`, `discount_authorizations` | `PricingService` único com precedência explícita usado em PDV, Faturas, Agendamentos, Catálogo Público e Portal; reajuste em lote com simulação; alçada de desconto auditada; `ConvenioService` e `ServicePriceTier` UI corrigidos. |
| **Etapa 4** | Estoque Operacional, Etiquetas e Scanner | `inventory_counts`, `inventory_count_items`, `label_print_logs` (+ índice/validação barcode e entrada de lotes em `PurchaseOrder`) | Scanner USB/câmera/manual funcionando em PDV, cadastro, entrada, saída, transferência e inventário; etiquetas A4 e térmica (barcode 1D + QR Code) auditadas; inventário físico com aprovação gerando `stock_movements`; reposição convertendo em `PurchaseOrder`. |
| **Etapa 5** | Agenda Consolidada da Equipe e Recursos | `clinic_resources`, `resource_blocks`, `appointment_waitlists` (+ timestamps `checked_in_at`/`started_at`/`completed_at`, `resource_id`, `resource_slot_lock_key` e especialidades) | `AppointmentBookingService` único com lock de profissional + recurso em todos os canais; visão consolidada com filtros; lista de espera/encaixes; painel operacional; correção de `StaffScheduleObserver`, timezone e `flow-board`. |
| **Etapa 6** | Biblioteca Clínica e Farmacológica | `clinical_library_entries`, `attendance_templates`, `clinical_content_revisions` (+ colunas de governança editorial, expansão farmacológica e contexto/variação de peso) | Governança clínica com aprovação restrita (CRMV); biblioteca + pesquisa + modelos SOAP integrados ao `MedicalRecordForm`; cálculo por peso + interações em tempo real na prescrição (sem inventar doses); gráfico/variação/alertas de peso ativos. |

---

## 2. Plano Detalhado da ETAPA 1 — Frente de Caixa Expressa e PDV (Próxima Etapa)

### 2.1. Estruturas Existentes Reaproveitadas (Zero Duplicação)
- `Invoice` e `InvoiceItem` (mantendo `origin = 'pdv'`, `unit`, `pricing_mode`, `inventory_batch_id`, `inventory_container_id`)
- `Product`, `Service`, `ServicePriceTier`, `Category`
- `PaymentService`, `PaymentGateway`, `PinPdvPollController`, provedores de pagamento e `processed_payment_webhooks`
- `InvoicePaid` + `DeductStockOnPaid` + `FractionalInventoryService` (`consume()` e `return()`) + `CalculateCommissionOnPaid`
- `NfeService` (`emitirNfce`, `cancelar`) e `NfseService` (`emitir`, `cancelar`)
- `BranchScoped` / `BranchContext` e `AuditLog` / `AuditObserver`

### 2.2. Banco de Dados e Migrations (Compatíveis com SQLite e MySQL 8.0)
1. **Alterações aditivas em `invoices`:**
   - `paid_at` promovido para `dateTime` (preservando horário exato para fechamento de caixa em MySQL 8);
   - `idempotency_key` (`string(80)->nullable()->unique()`) para bloqueio atômico de duplo clique/reenvio no PDV;
   - `cash_session_id` (`foreignId->nullable()`) vinculando vendas presenciais ao turno de caixa;
   - `status` compatível com `pending`, `partially_paid`, `paid`, `overdue`, `cancelled`, `refunded` (string/compatível com SQLite + MySQL sem quebrar dados existentes);
   - `refunded_amount` (`decimal(12,2)->default(0)`), `cancelled_at`, `cancelled_by`, `cancellation_reason`.
2. **Novas tabelas justificadas:**
   - `cash_registers`: caixas físicos/terminais por filial (`branch_id`, `name`, `code`, `is_active`).
   - `cash_sessions`: turnos de abertura/fechamento (`cash_register_id`, `branch_id`, `opened_by`, `closed_by`, `opened_at`, `closed_at`, `opening_balance`, `expected_balance`, `counted_balance`, `divergence_amount`, `divergence_justification`, `status` [`open`|`closed`], `notes`, índices por `(branch_id, status)` e `(opened_by, status)`).
   - `cash_movements`: livro imutável de caixa (`cash_session_id`, `branch_id`, `user_id`, `invoice_id`, `invoice_payment_id`, `invoice_refund_id`, `type` [`opening`|`sale_in`|`supply`|`bleed`|`expense_out`|`refund_out`|`closing_adjustment`], `payment_method`, `amount` `decimal(12,2)`, `description`, `justification`, `idempotency_key` unique, `occurred_at`).
   - `invoice_payments`: pagamentos individuais por fatura (`invoice_id`, `branch_id`, `cash_session_id`, `received_by`, `payment_gateway_id`, `method` [`dinheiro`|`pix`|`cartao_debito`|`cartao_credito`|`boleto`|`outro`], `amount` `decimal(12,2)`, `amount_received` `decimal(12,2)` nullable, `change_amount` `decimal(12,2)` default 0, `installments` `unsignedSmallInteger` default 1, `status` [`pending`|`confirmed`|`failed`|`refunded`|`cancelled`], `gateway_reference`, `nsu`, `card_brand`, `idempotency_key` unique, `paid_at`, `notes`).
   - `invoice_refunds` e `invoice_refund_items`: registros imutáveis de estorno/devolução (`invoice_id`, `branch_id`, `cash_session_id`, `processed_by`, `type` [`cancel`|`refund`|`return`], `total_refunded`, `reason`, `restock_items` bool, `commission_reversed` bool, `fiscal_action_status`, `idempotency_key` unique, itens devolvidos com `invoice_item_id`, `product_id`, `quantity`, `unit_price`, `total`, `restocked`).

### 2.3. Serviços de Domínio (Arquitetura Limpa)
1. **`App\Services\Pdv\PdvCatalogService`**:
   - Busca rápida paginada (`GET /pdv/catalog`) por nome de produto/serviço, SKU, código de barras, categoria e código interno;
   - Aba de favoritos/mais vendidos (derivada de `invoice_items` recentes da filial, sem carga pesada);
   - Consulta de disponibilidade real de estoque (incluindo alertas de lote/validade/produto vencido e venda fracionada).
2. **`App\Services\Pdv\CashSessionService`**:
   - `openSession()` (1 sessão aberta por operador/caixa na filial, com `opening_balance` e movimento `opening`);
   - `recordSupply()` (suprimento), `recordBleed()` (sangria com validação de saldo disponível em espécie), `recordMovement()`;
   - `summarizeSession()` (entradas por método, sangrias, suprimentos, estornos, saldo esperado em dinheiro);
   - `closeSession()` (conferência cega/assistida, cálculo exato de divergência, justificativa obrigatória quando `divergence_amount != 0`, histórico por operador/filial e relatório imprimível/PDF).
3. **`App\Services\Pdv\PdvCheckoutService`**:
   - Recalcula **100% no servidor** preços de produtos (`sale_price` / `fractional_sale_price`) e serviços (`ServicePriceTier` por espécie/porte do pet → `Service.price`), ignorando preços enviados pelo cliente;
   - Valida estoque com `lockForUpdate()`, bloqueia produto vencido (respeitando `InventoryBatch` e `Product.expiration_date`) e verifica vínculo `pet_id ↔ tutor_id`;
   - Valida alçada/permissão de desconto (`pdv.discount` / `pdv.discount.override`) e impede `discount > subtotal` ou `total < 0`;
   - Suporta **pagamento dividido/misto** e **parcelamento**, validando soma exata das parcelas (aritmética decimal/centavos sem erro de float);
   - Garante confirmação real: dinheiro e conciliação manual de balcão liquidam conforme regra do método; gateway/PIX dinâmico aguarda confirmação real do provedor/webhook/polling antes de marcar como `paid`;
   - Geração atômica de `invoice_number` (sem race condition) + `idempotency_key` contra duplo clique/reenvio;
   - Registra `invoice_payments`, `cash_movements` (para caixa aberto), dispara `InvoicePaid` somente após commit e quando fatura atingir liquidação total.
4. **`App\Services\Pdv\InvoiceRefundService`**:
   - Cancela vendas pendentes (`status = cancelled`) preservando histórico;
   - Estorna/devolve vendas faturadas/pagas (total ou parcial): cria `invoice_refunds` + `invoice_refund_items`, registra `refund_out` no caixa aberto (quando aplicável), reintegra estoque/lote via `FractionalInventoryService::return()` ou `StockMovement` auditado, estorna `CommissionLog` correspondente e orienta/aciona cancelamento fiscal (`NfeService`/`NfseService`) conforme prazo/estado da nota;
   - Bloqueia hard delete (`InvoiceController::destroy`) para faturas pagas/com movimentações.
5. **Correções de Integração Financeira:**
   - Corrigir `CalculateCommissionOnPaid` (idempotência por `invoice_id` + suporte a vendas PDV + filtro correto de `commissionable_type`/`commissionable_id`);
   - Corrigir `InvoiceController::store()` (validação de desconto/preço e bloqueio de total negativo) e `InvoiceController::pay()` (lock + `invoice_payments`);
   - Restaurar rotas de `CommissionController`, `BankAccountController` e `BankReconciliationController` se cabível ou validar impacto em permissões.

### 2.4. Permissões e Isolamento
- Novas permissões Spatie (com backward-compatibility para `super-admin`/`admin` e perfis `financial`/`receptionist`):
  - `pdv.access`, `pdv.discount`, `pdv.cancel`, `pdv.refund`, `cash-register.open`, `cash-register.bleed`, `cash-register.supply`, `cash-register.close`, `cash-register.reports`.
- Isolamento estrito por `branch_id` em todas as sessões de caixa, movimentações, faturas e buscas.
- Nenhum dado clínico (prontuário/exame/receita) exibido na tela do PDV.

### 2.5. Interface do PDV Expresso e Caixa
- Nova tela responsiva (`resources/views/pdv/index.blade.php` + modais/views de caixa `resources/views/cash-sessions/*`) respeitando a identidade visual do Amigo Bicho (verdes naturais, off-white, acessibilidade teclado/foco, operação ágil desktop/tablet/mobile):
  - Barra de busca rápida + campo dedicado de código de barras (Enter adiciona direto);
  - Filtros por aba (`Favoritos / Mais vendidos`, `Produtos`, `Serviços`) e por categoria;
  - Carrinho claro com preço unitário, quantidade, estoque/alerta de validade, regra aplicada, subtotal, desconto autorizado e total;
  - Seletor de tutor + pet (ou venda balcão sem tutor quando permitido);
  - Modal/seção de **Pagamento Misto / Dividido** (adicionar 1 ou mais formas: Dinheiro com cálculo de troco, PIX, Débito, Crédito com parcelas, Boleto, Gateway SmartPOS);
  - Indicador do status do Caixa no topo do PDV (Aberto/Fechado + atalhos Sangria, Suprimento, Fechamento) e botão Cancelar/Limpar venda;
  - Atalhos de teclado (`F2` busca, `F4` código de barras, `F8` pagamento/finalizar, `Esc` cancelar/limpar).

### 2.6. Plano de Testes da Etapa 1 (Todos obrigatórios da Seção 5.3)
- Suíte `tests/Feature/Pdv/PdvAndCashSessionTest.php` (usando `RefreshDatabase`, rodando em SQLite e MySQL 8.0 no CI):
  - Venda simples, múltiplos itens, produto, serviço (com `ServicePriceTier`), venda mista, venda sem tutor;
  - Pagamento dividido (PIX + Dinheiro + Cartão), pagamento parcelado, validação de soma exata;
  - Desconto autorizado vs. não autorizado vs. tampering de preço no payload (rejeitado/recalculado);
  - Estoque insuficiente e bloqueio de produto vencido;
  - Duplo clique e reenvio com mesmo `idempotency_key` (não duplica fatura, estoque, caixa ou comissão);
  - Falha durante pagamento gateway (rollback limpo sem baixa de estoque);
  - Cancelamento de venda pendente, estorno/devolução de venda paga (reintegração de estoque, estorno de comissão, saída de caixa, preservação histórica);
  - Ciclo completo de caixa: abertura, suprimento, sangria, venda, fechamento com divergência + justificativa obrigatória;
  - Isolamento estrito entre filiais e controle de permissões por operador;
  - Regressão: rodar toda a suíte consolidada das Fases 1–7 + incluir `feature/evolution-functional-project` no CI `phase1-ci.yml`.

### 2.7. Documentação da Etapa 1
- Criar/atualizar:
  - `resources/docs/user-manual/27-pdv-e-caixa.md` (Manual do PDV e Abertura/Fechamento de Caixa)
  - `docs/modernizacao/evolucao-funcional/etapa1-relatorio.md` (relatório obrigatório de 20 itens da Seção 15)
  - Atualização de permissões e integrações no Manual Técnico.

---

## 3. Critérios de Aceite da Etapa 0
- [x] Branch `feature/evolution-functional-project` criada a partir do HEAD real de `main` (`0674042`).
- [x] Branch `main` intacta; nenhum código funcional modificado.
- [x] Inventário real baseado em inspeção direta do código-fonte e execução real de testes.
- [x] Todos os 6 documentos obrigatórios gerados em `docs/modernizacao/evolucao-funcional/`.
- [ ] Revisão e aprovação humana explícita para iniciar a **Etapa 1 — Frente de Caixa Expressa e PDV**.
