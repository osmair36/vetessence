# Relatório Técnico — Etapa 1: Frente de Caixa Expressa e PDV

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 1 de 6 — Frente de Caixa Expressa e PDV  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `0674042` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Transformar o PDV existente do Amigo Bicho em uma **Frente de Caixa Expressa operacional, segura e auditável**, integrada ao financeiro oficial (`invoices` / `invoice_items`), ao estoque real (`products` / `inventory_batches` / `stock_movements` / `FractionalInventoryService`), às comissões (`commission_logs`), aos gateways de pagamento (`PaymentService`) e a um módulo completo de **Controle de Caixas e Turnos** (abertura, suprimento, sangria, fechamento com conferência de divergência, relatórios e estornos/devoluções parciais imutáveis).

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/00-diagnostico-geral.md`), foram identificadas as seguintes lacunas críticas no PDV anterior:

1. **Vulnerabilidade de preço no cliente:** `PdvController::checkout()` aceitava `items.*.price` vindo do navegador sem recálculo obrigatório no servidor.
2. **Ausência de bloqueio de estoque e validade:** permitia venda sem validação de saldo real nem de vencimento (`expiration_date` e `inventory_batches`).
3. **Sem controle de caixa/turnos:** não havia registro de abertura de turno, fundo de troco, suprimento, sangria, conferência de fechamento ou divergências.
4. **Sem pagamento misto ou parcelamento estruturado:** `invoices` armazenava apenas uma string `payment_method`, impedindo pagamento dividido (ex.: Dinheiro + PIX + Cartão) e cálculo auditável de troco/parcelas.
5. **Pagamento via gateway sem rollback ou estado pendente adequado:** risco de marcar fatura como paga antes da confirmação real ou gerar fatura/baixa de estoque quando o gateway falhava.
6. **Sem idempotência anti-duplo clique** no checkout do PDV.
7. **Bug em `CalculateCommissionOnPaid`:** ignorava vendas sem `appointment_id` (como vendas diretas de balcão do PDV), não filtrava corretamente `commissionable_type/id` e não garantia idempotência por `invoice_item_id`.
8. **Sem estorno/devolução parcial auditável** com retorno ao estoque e reversão proporcional de comissões, além de `InvoiceController::destroy()` permitir exclusão física de faturas.
9. **Handler global de autorização (`App\Exceptions\Handler`)** redirecionava mesmo requisições JSON (`expectsJson()`) para `/dashboard` com HTTP `302` em vez de retornar `403 JSON`.

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- **Faturamento oficial:** `App\Models\Invoice` e `App\Models\InvoiceItem` (com `origin = 'pdv'`), sem duplicar tabelas de vendas.
- **Evento oficial de liquidação:** `App\Events\InvoicePaid` e seus listeners já existentes (`DeductStockOnPaid`, `CalculateCommissionOnPaid`, `EmitirNfeOnPaid`, `EmitirNfseOnPaid`).
- **Estoque e fracionamento:** `Product`, `InventoryBatch`, `StockMovement` e `App\Services\FractionalInventoryService` (baixa e devolução).
- **Tabela de preços por espécie/porte:** `ServicePriceTier` consultada no servidor durante o checkout.
- **Gateways de pagamento:** `PaymentGateway` e `App\Services\PaymentService::charge($invoice, 'pdv')`.
- **Multi-filial e RBAC:** trait `BelongsToBranch` e `spatie/laravel-permission` (com `Gate::before` para `super-admin`).
- **Layout AdminLTE + Sidebar 3D + Botão Voltar global (`smart-back.js`)** preservados integralmente.

---

## 4. Novas Funcionalidades Implementadas

1. **Catálogo Rápido Paginado (`PdvCatalogService`):**
   - Busca por nome, SKU, código de barras, categoria ou código interno (`#ID`).
   - Busca exata por leitor de código de barras USB (`Enter` adiciona direto ao carrinho).
   - Abas rápidas: *Mais Vendidos* (últimos 90 dias), *Produtos*, *Serviços* e *Todos*, além de filtro por categoria.
   - Indicadores de estoque em tempo real e status de validade (`is_expired`, `expiring_soon`, `nearest_expiration`).
2. **Checkout Expresso Transacional e Seguro (`PdvCheckoutService`):**
   - Recálculo 100% no servidor de preços de produtos, fracionados e serviços (incluindo `ServicePriceTier` por espécie/porte do pet), ignorando qualquer valor adulterado do cliente.
   - Bloqueio transacional (`lockForUpdate`) para estoque insuficiente, produto inativo, produto vencido (`expiration_date`) ou lotes (`InventoryBatch`) sem saldo válido.
   - Suporte a venda anônima (balcão), venda vinculada a tutor/pet (sem expor dados clínicos), venda simples e venda mista (produtos + serviços).
   - Pagamento único ou dividido (múltiplas formas simultâneas: Dinheiro, PIX, Débito, Crédito, Boleto, Transferência, Convênio, Outro) com validação em centavos inteiros da soma exata.
   - Parcelamento em cartão de crédito (`1x` a `12x`), NSU, bandeira e cálculo automático de troco em dinheiro.
   - Desconto protegido por permissão `pdv.discount`, gravando `discount_authorized_by` e `discount_reason`.
   - Chave de idempotência (`idempotency_key`) prevenindo duplicidade em duplo clique.
   - Integração com gateway de pagamento preservando `status = 'pending'` até confirmação externa e realizando rollback completo se a cobrança falhar.
3. **Controle Completo de Caixa e Turnos (`CashSessionService` e `CashSessionController`):**
   - Cadastro de terminais de caixa (`cash_registers`) por filial com criação automática de caixa padrão quando inexistente.
   - Abertura de turno (`cash_sessions`) com fundo de troco e bloqueio contra dois turnos simultâneos no mesmo terminal ou para o mesmo operador.
   - Suprimento (`supply`), Sangria (`bleed`, com validação de saldo em gaveta e permissão dedicada `cash-register.bleed`), lançamento automático de vendas em caixa (`sale_in`) e estornos em dinheiro (`refund_out`).
   - Fechamento de turno com conferência por meio de pagamento, cálculo de saldo esperado em centavos, justificativa obrigatória em caso de divergência e lançamento auditável de ajuste (`closing_adjustment`).
   - Relatório de fechamento para impressão e exportação em PDF (`/caixa/{sessao}/relatorio` e `/caixa/{sessao}/pdf`).
4. **Cancelamento e Estorno Imutável (`InvoiceRefundService`):**
   - Cancelamento de faturas pendentes (`cancelPending`) com motivo obrigatório e permissão `pdv.cancel`.
   - Estorno total ou devolução parcial de itens de faturas pagas (`refund`) com permissão `pdv.refund`, registro em `invoice_refunds` / `invoice_refund_items`, retorno automático de produtos ao estoque, reversão proporcional e auditável de `commission_logs`, lançamento de saída no caixa (quando dinheiro) e marcação de pendência fiscal (quando há NFC-e/NFS-e emitida).
   - Bloqueio de exclusão física (`InvoiceController::destroy`) para faturas pagas ou com movimentações financeiras.
5. **Interface Responsiva do PDV e Caixa:**
   - Nova tela `/pdv` com atalhos de teclado (`F2`, `F4`, `F8`, `Esc`), modais de caixa (abrir, suprimento, sangria), carrinho em tempo real e layout responsivo desktop/mobile.
   - Telas de gestão de caixas (`/caixa`, `/caixa/{sessao}`, `/caixa/{sessao}/relatorio`), link *Caixa / Turnos* no menu *Financeiro* e seção de pagamentos/estornos em `invoices/show`.

---

## 5. Correções Aplicadas

- **`App\Listeners\CalculateCommissionOnPaid`:** corrigido para aceitar operador do PDV (`$invoice->user_id`) quando não há consulta (`appointment`), filtrar corretamente `commissionable_type/id` nas taxas de comissão e garantir idempotência por `invoice_item_id`.
- **`App\Models\Invoice::generateNumber()`:** hardened com `lockForUpdate()` dentro de transação para eliminar race condition na numeração `FAT-YYYY-NNNNNN`.
- **`App\Http\Controllers\InvoiceController`:** endurecida validação de desconto no `store()`, bloqueado `destroy()` destrutivo em faturas pagas/transacionadas e atualizado `pay()` para registrar `InvoicePayment` + `CashMovement` dentro de transação.
- **`App\Exceptions\Handler`:** requisições JSON (`expectsJson()`) que disparam `AuthorizationException` ou `AccessDeniedHttpException` agora retornam HTTP `403` em JSON (mantendo o redirect com flash error para navegações HTML).
- **Compatibilidade MySQL 8.0 InnoDB em rollback (`7c52f1f`):** Run #34 detectou erro `1553` no rollback do índice composto `commission_logs_invoice_user_item_idx` em MySQL 8.0 InnoDB; corrigido liderando o índice por `invoice_item_id` e separando `dropForeign` → `dropIndex` → `dropColumn` no `down()`, validado com sucesso na Run #35.

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_191500_create_cash_register_and_invoice_payment_tables.php`
- `database/migrations/2026_12_21_191600_enhance_invoices_and_commissions_for_pdv.php`
- `database/migrations/2026_12_21_191700_seed_pdv_and_cash_register_permissions.php`
- `app/Models/CashRegister.php`
- `app/Models/CashSession.php`
- `app/Models/CashMovement.php`
- `app/Models/InvoicePayment.php`
- `app/Models/InvoiceRefund.php`
- `app/Models/InvoiceRefundItem.php`
- `app/Services/Pdv/PdvCatalogService.php`
- `app/Services/Pdv/CashSessionService.php`
- `app/Services/Pdv/PdvCheckoutService.php`
- `app/Services/Pdv/InvoiceRefundService.php`
- `app/Http/Controllers/CashSessionController.php`
- `resources/views/cash-sessions/index.blade.php`
- `resources/views/cash-sessions/show.blade.php`
- `resources/views/cash-sessions/print.blade.php`
- `resources/docs/user-manual/27-pdv-e-caixa.md`
- `tests/Feature/Pdv/PdvAndCashSessionTest.php`
- `docs/modernizacao/evolucao-funcional/etapa1-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Models/Invoice.php`
- `app/Models/InvoiceItem.php`
- `app/Models/CommissionLog.php`
- `app/Listeners/CalculateCommissionOnPaid.php`
- `app/Providers/AppServiceProvider.php`
- `app/Exceptions/Handler.php`
- `app/Http/Controllers/PdvController.php`
- `app/Http/Controllers/InvoiceController.php`
- `routes/web.php`
- `resources/views/pdv/index.blade.php`
- `resources/views/invoices/show.blade.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `.github/workflows/phase1-ci.yml`

---

## 8. Migrations Criadas e Estratégia de Rollback

1. **`2026_12_21_191500_create_cash_register_and_invoice_payment_tables.php`**
   - *Up:* cria `cash_registers`, `cash_sessions`, `invoice_payments`, `invoice_refunds`, `invoice_refund_items` e `cash_movements` com FKs e índices por filial/status/sessão.
   - *Down:* remove as 6 tabelas na ordem inversa de dependência (`dropIfExists`).
2. **`2026_12_21_191600_enhance_invoices_and_commissions_for_pdv.php`**
   - *Up:* adiciona `cash_session_id`, `idempotency_key` (unique), `refunded_amount`, `cancelled_at`, `cancelled_by`, `cancellation_reason`, `discount_authorized_by`, `discount_reason` em `invoices`; amplia `invoices.status` para `VARCHAR(30)` e `invoices.paid_at` para `DATETIME` (compatível com SQLite e MySQL); adiciona `pricing_rule_source` em `invoice_items`; adiciona `invoice_item_id`, `reversed_at`, `reversed_by`, `reversal_reason` em `commission_logs`.
   - *Down:* remove os índices, FKs e colunas adicionadas (tratando diferenças de driver SQLite/MySQL com segurança).
3. **`2026_12_21_191700_seed_pdv_and_cash_register_permissions.php`**
   - *Up:* cria as 9 permissões granulares (`pdv.*` e `cash-register.*`) e concede aos papéis compatíveis tanto por `slug` quanto por `name` em português/inglês.
   - *Down:* remove as 9 permissões criadas e limpa o cache do `PermissionRegistrar`.

**Validação de reversibilidade:** executada com sucesso (`migrate`, `migrate:rollback --step=3` e `migrate`) em SQLite local e no job **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** do GitHub Actions.

---

## 9. Tabelas Novas ou Alteradas e Justificativa

| Tabela | Tipo | Justificativa técnica |
|--------|------|-----------------------|
| `cash_registers` | Nova | Não existia cadastro de terminais físicos/lógicos de caixa por filial. |
| `cash_sessions` | Nova | Necessária para ciclo de abertura, fechamento, saldo esperado/contado e divergências por turno. |
| `cash_movements` | Nova | Livro-razão imutável de entradas/saídas de gaveta (`opening`, `sale_in`, `supply`, `bleed`, `refund_out`, `closing_adjustment`). |
| `invoice_payments` | Nova | `invoices.payment_method` (string única) não comportava pagamento dividido, parcelamento, troco, NSU nem status individual por parcela. |
| `invoice_refunds` | Nova | Registro auditável de estornos totais/parciais sem deletar faturas pagas. |
| `invoice_refund_items` | Nova | Controle por item de quantidades devolvidas e valores estornados (evitando devolução acima do comprado). |
| `invoices` | Alterada | Vínculo com `cash_session_id`, `idempotency_key`, total estornado, auditoria de desconto e cancelamento, além de `status` ampliado (`partially_paid`, `refunded`, `cancelled`). |
| `invoice_items` | Alterada | Registro de `pricing_rule_source` para rastreabilidade do preço aplicado (preparando também a Etapa 3). |
| `commission_logs` | Alterada | Vínculo `invoice_item_id` (idempotência) e campos de reversão (`reversed_at`, `reversed_by`, `reversal_reason`) sem apagar histórico. |

---

## 10. Rotas e Permissões Criadas/Alteradas

| Rota | Método | Permissão / Middleware | Ação |
|------|--------|------------------------|------|
| `/pdv` (`pdv.index`) | `GET` | `can:pdv.access` | Interface Expressa do PDV |
| `/pdv/catalog` (`pdv.catalog`) | `GET` | `can:pdv.access` | Catálogo paginado (busca, barcode, favoritos, categoria) |
| `/pdv/search` (`pdv.search`) | `GET` | `can:pdv.access` | Busca rápida de tutores e pets (sem dados clínicos) |
| `/pdv/service-tiers/{service}` (`pdv.service-tiers`) | `GET` | `can:pdv.access` | Preços de serviço por espécie/porte |
| `/pdv/checkout` (`pdv.checkout`) | `POST` | `can:pdv.access` (+ `pdv.discount` se desconto > 0) | Checkout transacional com recálculo servidor |
| `/faturas/{invoice}/estornar` (`invoices.refund`) | `POST` | `can:pdv.refund` | Estorno total ou devolução parcial |
| `/caixa` (`cash-sessions.index`) | `GET` | `can:pdv.access` | Painel do turno atual e histórico de caixas |
| `/caixa/terminais` (`cash-sessions.registers.store`) | `POST` | `can:cash-register.open` | Cadastro de terminal de caixa |
| `/caixa/abrir` (`cash-sessions.open`) | `POST` | `can:cash-register.open` | Abertura de turno |
| `/caixa/{cashSession}` (`cash-sessions.show`) | `GET` | `can:pdv.access` (+ validação filial) | Detalhes e livro de movimentações do turno |
| `/caixa/{cashSession}/suprimento` (`cash-sessions.supply`) | `POST` | `can:cash-register.supply` | Lançamento de suprimento |
| `/caixa/{cashSession}/sangria` (`cash-sessions.bleed`) | `POST` | `can:cash-register.bleed` | Lançamento de sangria |
| `/caixa/{cashSession}/fechar` (`cash-sessions.close`) | `POST` | `can:cash-register.close` | Fechamento com conferência e divergência |
| `/caixa/{cashSession}/relatorio` (`cash-sessions.report`) | `GET` | `can:cash-register.reports` | Relatório HTML para impressão |
| `/caixa/{cashSession}/pdf` (`cash-sessions.pdf`) | `GET` | `can:cash-register.reports` | Relatório PDF do fechamento |

---

## 11. Integrações Realizadas

- **Financeiro (`Invoice` / `InvoiceItem` / `InvoicePaid`):** vendas PDV geram faturas oficiais com `origin = 'pdv'` e disparam `InvoicePaid` pós-commit quando 100% quitadas.
- **Estoque (`DeductStockOnPaid`, `FractionalInventoryService`, `InventoryBatch`, `StockMovement`):** validação transacional na venda + baixa automática + devolução automática ao estoque em estorno/devolução parcial.
- **Comissões (`CalculateCommissionOnPaid`, `CommissionLog`):** cálculo idempotente para operador do PDV e reversão proporcional auditável em estornos.
- **Fiscal (`EmitirNfeOnPaid`, `EmitirNfseOnPaid`):** mantidos intactos no disparo de `InvoicePaid`; estorno sinaliza pendência de cancelamento fiscal quando há nota emitida.
- **Gateways (`PaymentService`):** pagamento via gateway no PDV usa `PaymentService::charge($invoice, 'pdv')`, mantendo fatura pendente até confirmação externa e realizando rollback total em erro.
- **Multi-filial (`BelongsToBranch`):** terminais, sessões, movimentações, faturas e pagamentos isolados por `branch_id`.

---

## 12. Testes Automatizados Criados e Executados

### Nova suíte criada (`tests/Feature/Pdv/PdvAndCashSessionTest.php` — 11 testes, 130 asserções)
1. `catalog search by name sku barcode category and internal code`
2. `simple mixed and anonymous sales recalculate server price and block tampering`
3. `split payment installments and exact sum validation`
4. `authorized vs unauthorized discount`
5. `blocks insufficient stock and expired products or batches`
6. `double click idempotency and commission dedup`
7. `gateway payment failure rolls back cleanly and pending gateway does not mark paid`
8. `cash session lifecycle supply bleed sale divergence and refund`
9. `partial return and pending cancellation`
10. `branch isolation and operator permissions`
11. `invoice immutability manual pay cash linkage and views render`

### Comandos executados localmente (SQLite `:memory:` e Node.js)
- `vendor/bin/phpunit --display-deprecations --display-phpunit-deprecations --testdox tests/Feature/Pdv/PdvAndCashSessionTest.php`
- Suíte consolidada de regressão (24 arquivos PHPUnit: Fases 1, 3, 4, 5, 7 + Navegação/3D + Etapa 1 PDV/Caixa)
- `node --test tests/Pwa/service-worker.test.mjs`

---

## 13. Resultados Reais dos Testes

- **Etapa 1 isolada (SQLite `:memory:`):** `OK (11 tests, 130 assertions)` — 0 falhas, 0 erros, 0 depreciações.
- **Regressão consolidada local (24 arquivos PHPUnit em SQLite `:memory:`):** `OK (150 tests, 1807 assertions)` — 0 falhas, 0 erros, 0 depreciações.
- **Testes PWA Service Worker (Node.js):** `10/10 passed` — 0 falhas.
- **GitHub Actions CI — Run #35 (commit técnico `7c52f1f`):** **100% APROVADO (`success`)** nos dois jobs:
  - **Job `Testes (PHP 8.4 + SQLite)`:** `success` (Fases 1, 3, 4, 5, 7 + Etapa 1 PDV/Caixa/Navegação + Node SW + `composer audit` sem vulnerabilidades + `npm audit --omit=dev` + `npm run build:portal`) — https://github.com/osmair36/vetessence/actions/runs/50922806171/job/157195481299
  - **Job `Testes (PHP 8.4 + MySQL 8.0 InnoDB)` (`DB_STRICT_MODE=true`):** `success` (`migrate:fresh` + `migrate:rollback --step=3` + `migrate` + Fases 1, 3, 4, 5, 7 + Etapa 1 PDV/Caixa/Navegação) — https://github.com/osmair36/vetessence/actions/runs/50922806171/job/157195480728

---

## 14. Evidências de Funcionamento das Telas e Fluxos

Verificação executada em **Playwright + Google Chrome headless** sobre cópia isolada de banco SQLite migrado (`scratch/pdv_verify.sqlite`, sem alterar `database/database.sqlite`):

- **Console errors:** `0` | **Page errors:** `0` | **HTTP >= 400 errors:** `0`.
- **Regressão Dashboard (`1366x650`):** `scrollHeight = 650px`, `innerHeight = 650px`, `scrollWidth = 1366px` — tela única preservada integralmente.
- **Fluxo real executado no navegador:**
  1. Login `super@vet.com` → navegação para `/pdv`.
  2. Abertura de turno no modal `#pdvOpenCashModal` com saldo inicial `R$ 150,00`.
  3. Seleção de serviço (`R$ 250,00`) e finalização de venda: retorno real `"Venda FAT-2026-000001 registrada! Total: R$ 250,00. Ver fatura · Imprimir recibo"`.
  4. Navegação para `/caixa`: exibiu `Saldo Inicial R$ 150,00`, `Vendas em Dinheiro + R$ 250,00`, `Esperado em Gaveta R$ 400,00`.
  5. Navegação para `/caixa/1`: exibiu livro de movimentações completo (`Abertura + R$ 150,00` e `Venda / Recebimento FAT-2026-000001 + R$ 250,00`) e botões de impressão/PDF.
  6. Visualização mobile (`390x844`) em `/pdv`: cartões de catálogo, filtros e controles empilhados corretamente; pill de caixa atualizado para `Gaveta: R$ 400,00`.

---

## 15. Resultados de Segurança, Permissões e Isolamento

- **Server-side pricing:** tentativas de envio de `price: 0.01` para produto de `R$ 100,00` foram ignoradas e faturadas pelo preço oficial do banco (`R$ 100,00`).
- **RBAC granular:** usuário sem `pdv.access` bloqueado com `403 JSON` na API e redirect com flash error no HTML; recepção sem `pdv.discount` bloqueada com `422` ao tentar desconto; recepção sem `cash-register.bleed` bloqueada com `403` na sangria.
- **Isolamento multi-filial:** operador da Filial B bloqueado com `403` ao consultar sessão da Filial A e com `422` ao tentar vincular venda no caixa da Filial A.
- **Privacidade clínica:** `/pdv/search` retorna exclusivamente dados cadastrais mínimos do tutor e espécie/porte dos pets, sem prontuários, exames ou prescrições.
- **Integridade financeira:** exclusão destrutiva de fatura paga bloqueada; estornos preservam histórico de `invoices`, `invoice_payments`, `invoice_refunds`, `cash_movements` e `commission_logs`.

---

## 16. Impacto nas Próximas Etapas

- **Etapa 2 (CRM e Conta-Corrente do Tutor):** os novos modelos `invoice_payments`, `invoice_refunds` e `cash_movements` já fornecem base exata para extrato financeiro, saldo devedor/crédito e quitação parcial do tutor.
- **Etapa 3 (Políticas Comerciais e Preços):** a coluna `invoice_items.pricing_rule_source` e o ponto único de resolução de preço em `PdvCheckoutService` foram desenhados para conectar diretamente o motor futuro de regras de preço, descontos por perfil e margem mínima.
- **Etapa 4 (Estoque Operacional e Scanner):** `PdvCatalogService` já oferece leitura direta por código de barras/SKU e leitura de validade por `InventoryBatch`.

---

## 17. Limitações, Ressalvas ou Pendências

1. **Integração real com terminal físico SmartPOS / Mercado Pago Point / PIX Dinâmico PSP:** validada via mock/contrato em testes automatizados; depende de credenciais de homologação reais para validação ponta a ponta com o provedor externo.
2. **Navbar AdminLTE em viewport `390px`:** a largura horizontal excedente (`534px`) medida no mobile provém dos 4 itens pré-existentes da barra superior global do AdminLTE (`Lembretes de Banho e Tosa`, usuário, `Manual`, `Sair`), e não do layout do PDV (que empilha dentro de `390px`).
3. **Suite legada pré-existente:** `Stage1BaseFixesAndDynamicPixTest.php:287` continua falhando por preceder o cabeçalho obrigatório `X-Webhook-Timestamp` da Fase 1 (já registrado na Etapa 0; mantido fora de escopo da Etapa 1).

---

## 18. Instruções para Homologação Manual

1. Acesse o ambiente de desenvolvimento na branch `feature/evolution-functional-project` e execute `php artisan migrate`.
2. Acesse **Financeiro → PDV — Ponto de Venda** (`/pdv`).
3. Clique em **Abrir Caixa**, escolha o terminal e informe um fundo de troco (ex.: `R$ 100,00`).
4. Teste a busca rápida (`F2`), leitor/digitação de código de barras (`F4`), filtros de categoria e abas (*Mais Vendidos*, *Produtos*, *Serviços*).
5. Adicione um produto e um serviço ao carrinho, teste **Dividir pagamento** (ex.: metade Dinheiro com troco + metade PIX) e clique em **Finalizar Venda (`F8`)**.
6. Acesse **Financeiro → Caixa / Turnos** (`/caixa`), abra o turno atual, registre um **Suprimento** e uma **Sangria** (com perfil Financeiro/Admin), confira o **Livro de Movimentações**, feche o turno testando uma divergência com justificativa e emita o **Relatório PDF**.
7. Abra a fatura gerada em **Financeiro → Faturas** e teste o **Estorno Parcial / Total**, conferindo o retorno de estoque e a reversão da comissão.

---

## 19. Hash dos Commits e Branch Utilizada

- **Branch:** `feature/evolution-functional-project`
- **Commit Etapa 0:** `6595d82`
- **Commit Etapa 1 (implementação + testes + CI + manuais):** `88cd3d8`
- **Commit Etapa 1 (correção de rollback MySQL 8.0 InnoDB):** `7c52f1f`
- **Branch `main`:** `0674042` (`v1.33.1`) — inalterada, sem merge, sem deploy e sem release.

---

## 20. Status de CI e Classificação Final da Etapa

- **Status do CI (GitHub Actions — Run #35):** **APROVADO (`success`)** nos dois jobs:
  - Run #35: https://github.com/osmair36/vetessence/actions/runs/50922806171
  - SQLite + Node.js + Audits + Build: `success` (https://github.com/osmair36/vetessence/actions/runs/50922806171/job/157195481299)
  - MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`) + Migrations Up/Down/Up: `success` (https://github.com/osmair36/vetessence/actions/runs/50922806171/job/157195480728)
- **Classificação Final:** **ETAPA 1 — APROVADA TECNICAMENTE EM DESENVOLVIMENTO (COM RESSALVA DE HOMOLOGAÇÃO EXTERNA DE HARDWARE/GATEWAY REAL), AGUARDANDO APROVAÇÃO HUMANA EXPLÍCITA PARA INICIAR A ETAPA 2.**
