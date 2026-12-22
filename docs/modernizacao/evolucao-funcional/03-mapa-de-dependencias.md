# Mapa de Dependências Técnicas e Ordem de Implementação (Etapa 0)

**Projeto:** Amigo Bicho (`osmair36/vetessence`)  
**Branch:** `feature/evolution-functional-project` | **Base:** `0674042` (`v1.33.1`)  
**Data:** 2026-12-21  

---

## 1. Grafo de Dependências Entre as Seis Etapas

```mermaid
flowchart TD
    E0["Etapa 0: Auditoria & Diagnóstico\n(Concluída)"]
    E1["Etapa 1: PDV Expresso & Caixa\n• InvoicePayments + CashSessions\n• Recálculo server-side básico\n• Estornos & Comissões corrigidas"]
    E2["Etapa 2: CRM & Conta-Corrente\n• Ledger TutorAccountEntries\n• Extrato consolidado (consome InvoicePayments)\n• Pagamento com Crédito no PDV"]
    E3["Etapa 3: Políticas Comerciais & Preços\n• PricingService central único\n• Tabelas, Promoções, Alçadas, Reajuste\n• Plugado em PDV, Faturas, Catálogo e Portal"]
    E4["Etapa 4: Estoque, Scanner & Etiquetas\n• Scanner unificado (USB/câmera) plugado no PDV\n• Lotes/Recebimento PO/FEFO/Inventário\n• Etiquetas A4/Térmica"]
    E5["Etapa 5: Agenda Consolidada & Recursos\n• AppointmentBookingService unificado\n• Salas/Equipamentos + Waitlist + Locks\n• Painel Operacional"]
    E6["Etapa 6: Biblioteca Clínica & Farmacologia\n• Governança clínica transversal\n• SOAP + Bulário + Interações + Peso"]
    REG["Regressão Integrada Final\n(SQLite + MySQL 8 + Playwright + Docs)"]

    E0 --> E1
    E1 --> E2
    E1 --> E3
    E2 --> E3
    E1 --> E4
    E3 --> E4
    E0 --> E5
    E4 --> E6
    E5 --> E6
    E2 --> REG
    E3 --> REG
    E4 --> REG
    E5 --> REG
    E6 --> REG
```

---

## 2. Matriz de Dependências Detalhada

| Etapa | Depende de | Fornece para etapas seguintes | Pontos de acoplamento a preparar já no desenho |
|---|---|---|---|
| **Etapa 1 — PDV e Caixa** | Base atual (`Invoice`, `InvoiceItem`, `PaymentService`, `DeductStockOnPaid`, `FractionalInventoryService`, `NfeService`, `NfseService`) | Tabela `invoice_payments` (base para extrato da Etapa 2 e créditos); estrutura `cash_sessions`/`cash_movements`; fluxo de estorno transacional; contrato de `PdvCheckoutService` pronto para plugar `PricingService` (Etapa 3), crédito de conta-corrente (Etapa 2) e scanner (Etapa 4). | Criar interface/ponto de extensão para cálculo de preço (inicialmente resolve produto/serviço/tier no servidor; na Etapa 3 delega ao `PricingService`) e para forma de pagamento `tutor_credit` (habilitada na Etapa 2). |
| **Etapa 2 — CRM e Conta-Corrente** | Etapa 1 (`invoice_payments`, `cash_sessions`, `invoice_refunds`, `invoices.paid_at` como `datetime`) | Ledger `tutor_account_entries`, método `tutor_credit` no PDV/Faturas, extrato consolidado do tutor, serviço de indicadores CRM e `tutor_contacts`. | `CustomerGroup` / segmentos comerciais da Etapa 2 preparam terreno limpo para preços por grupo de clientes na Etapa 3 (sempre sem dados clínicos). |
| **Etapa 3 — Políticas de Preços** | Etapas 1 e 2 (`PdvCheckoutService`, `InvoiceController`, `OnlineCatalogService`, `ConvenioService`, grupos de clientes) | `PricingService` único consumido por PDV, Faturas, Agendamentos (`GenerateInvoiceFromAppointment`), Catálogo Público, Loja Online e Portal; `discount_authorizations`; `price_histories`. | Deve manter `OnlineCatalogService` e testes das Fases 1–7 100% verdes (retrocompatibilidade de assinatura e snapshot). |
| **Etapa 4 — Estoque, Etiquetas e Scanner** | Etapa 1 (campo barcode no PDV e estorno/devolução); base `InventoryBatch`, `InventoryContainer`, `PurchaseOrder` | Scanner unificado plugado no PDV, Recebimento, Transferência e Inventário; entrada real de lotes no `PurchaseOrderController::receive()`; `StockForecastService` corrigido; etiquetas A4/térmica; inventário físico auditado. | Necessitará adicionar biblioteca leve de código de barras 1D (ex.: `picqer/php-barcode-generator`) em `composer.json` e verificar `composer audit` limpo. |
| **Etapa 5 — Agenda Consolidada** | Base atual (`Appointment`, `StaffSchedule`, `VetAvailabilityService`, `PortalAppointmentService`, `OnlineReservationService`) | `AppointmentBookingService` único com trava de profissional + recurso; `clinic_resources`; `appointment_waitlists`; painel operacional e correções de `StaffScheduleObserver` e FullCalendar. | **Crítico:** manter 100% de compatibilidade com Portal do Tutor, `OnlineSlotReservation`, e testes de concorrência multiprocesso (`PortalSecurityDeepVerificationTest`). |
| **Etapa 6 — Biblioteca Clínica e Farmacologia** | Base clínica + Etapa 4 (produtos/lotes/farmácia) + Etapa 5 (agendamentos/contexto de medição de peso) | Governança editorial transversal, biblioteca clínica, modelos SOAP, farmacologia integrada à prescrição com checagem de interações em tempo real e evolução de peso com gráficos/alertas. | Preservar integralmente `shared_with_tutor NOT NULL DEFAULT 0`, assinatura digital `DigitalSignable`, QR público de receitas (`/r/{hash}`) e testes de privacidade da Fase 1. |

---

## 3. Dependências Externas e de Ambiente

| Dependência | Situação Atual | Impacto |
|---|---|---|
| **SQLite (`:memory:` e arquivo local)** | Operacional localmente e no CI (`phase1-ci.yml`). | Todas as migrations novas devem ser 100% compatíveis com SQLite (cuidar com `ALTER COLUMN`/enum/check constraints). |
| **MySQL 8.0 InnoDB** | Homologado no job `mysql` do GitHub Actions (`phase1-ci.yml`). Não há servidor MySQL local acessível neste host Windows sem credenciais. | Adicionar `feature/evolution-functional-project` ao gatilho `push` de `.github/workflows/phase1-ci.yml` na Etapa 1 para validar cada etapa em SQLite + MySQL 8.0 reais no CI. |
| **Scanner USB / Câmera / Impressora Térmica** | Sem hardware físico acoplado ao servidor de CI. | Scanner USB (modo teclado/Enter) e geração de PDF A4/térmica serão testados automaticamente via Playwright/PHPUnit; teste em impressora física e leitor óptico real ficará documentado como homologação operacional. |
| **Gateways PIX / SmartPOS / WhatsApp Cloud API / NFe / NFSe** | Sem credenciais reais de produção (proibido transação/envio real). | Cobertura completa com mocks/fakes e contratos reais; validação com PSP/SEFAZ/Meta real permanece como homologação operacional. |
| **Testes legados (`ModuleTestCase`)** | Utilizam `DatabaseTransactions` em vez de `RefreshDatabase` (falham em SQLite `:memory:` sem schema pré-migrado). | Todos os novos testes das Etapas 1 a 6 usarão `RefreshDatabase` e rodarão tanto em SQLite `:memory:` quanto em MySQL 8.0 no CI. |
