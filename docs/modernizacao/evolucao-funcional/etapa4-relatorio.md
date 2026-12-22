# Relatório Técnico — Etapa 4: Estoque Operacional, Etiquetas e Scanner

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 4 de 6 — Estoque Operacional, Etiquetas e Scanner  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `06740425da3379c299508b1d8ffecc3b61638dfb` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Modernizar e estabilizar a operação diária de estoque do Amigo Bicho aproveitando integralmente as tabelas e serviços já existentes (`products`, `stock_movements`, `inventory_batches`, `inventory_containers`, `purchase_orders`, `medication_reservations`), entregando:
- Correção das falhas operacionais identificadas na auditoria (recebimento de pedido de compra sem entrada de estoque e vulnerável a IDOR, ajuste manual de estoque sem direção explícita, transferência sem validação transacional de saldo, previsão de reposição ignorando saídas `'out'` e sem conversão para pedido de compra, e autorização/route-binding em `MedicationReservationController`);
- Scanner operacional unificado (leitor USB por emulação de teclado, câmera nativa `BarcodeDetector` sem CDN externo e digitação manual) para produtos, lotes e recipientes fracionados, com tratamento explícito de código ambíguo e código desconhecido;
- Motor completo de etiquetas com código de barras 1D (Code128B em SVG nativo) + QR Code (PNG Data URI), múltiplos layouts A4 e térmicos, exportação HTML e PDF e log imutável de auditoria/reimpressão (`label_print_logs`);
- Fluxo de inventário físico (`inventory_counts` / `inventory_count_items`) com escopos parcial, categoria e completo, contagem rápida via scanner (+1) e manual, apuração de divergências em quantidade/valor e aprovação segregada por permissão gerando movimentações oficiais idempotentes em `stock_movements`.

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/01-matriz-funcionalidades.md`), foram identificadas as seguintes falhas e lacunas na Frente 4:
1. **`PurchaseOrderController::receive()`:** não incrementava `products.stock`, não gerava `stock_movements` (`entry`), não criava/atualizava `inventory_batches` e aceitava `item_id` de outro pedido de compra (IDOR).
2. **`StockController::store()` e `transfer()`:** ajuste manual (`type=adjustment`) não diferenciava entrada (+) vs saída (−), truncava silenciosamente saldos negativos em vez de validar e `transfer()` não validava saldo sob lock transacional.
3. **`StockForecastService`:** `calculateAvgDailyConsumption()` ignorava movimentações `type='out'` (usadas por PDV/vendas/fracionamento/vacinas); `suggestPurchaseOrder()` ignorava `min_stock` quando `reorder_point=0`, não descontava pedidos de compra em aberto (`draft`/`ordered`), não indicava lotes a vencer e não convertia sugestões em pedidos de compra.
4. **`MedicationReservationController`:** ausência de middleware `can:estoque` e divergência de parâmetro no route-model binding (`{medicationReservation}`).
5. **`resources/views/scanner.blade.php`:** quebrado (usava `@push('js')` em vez de `@push('scripts')` e dependia de CDN externo `unpkg.com/html5-qrcode`), sem consulta backend unificada nem suporte a leitor USB/lotes/fracionados.
6. **`ProductController::index()`:** não filtrava por `?barcode=` vindo do scanner.
7. **Inexistência** de módulos de emissão auditada de etiquetas (1D + QR) e de inventário físico com aprovação segregada.

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- `Product`, `StockMovement`, `InventoryBatch` (`quantity_received`, `quantity_available`, `expiration_date`, `unit`, `status`), `InventoryContainer` (`identifier`, `initial_quantity`, `available_quantity`, `beyond_use_at`, `batch`).
- `PurchaseOrder` e `PurchaseOrderItem` (`generateNumber()`, status `draft` / `ordered` / `received`).
- `MedicationReservation`, `Supplier`, `Category`, `Branch`.
- `PricingService` (Etapa 3) para exibir sempre o preço oficial vigente no Scanner e nas Etiquetas.
- `Endroid\QrCode\Builder\Builder` + `PngWriter` (já instalado no projeto) e `Barryvdh\DomPDF\Facade\Pdf` (já instalado).
- Spatie Permission + `AppServiceProvider` Gates + `BranchContext` + AdminLTE 3D + botão `Voltar` global.

---

## 4. Novas Funcionalidades Implementadas

1. **Scanner Operacional (`/scanner` e `GET /scanner/lookup`):**
   - `App\Services\Inventory\ScannerLookupService` + `App\Http\Controllers\ScannerController` + `resources/views/scanner.blade.php`.
   - Suporte nativo a **leitor USB** (auto-foco + Enter contínuo), **câmera nativa do navegador (`BarcodeDetector` API)** sem CDN externo (com fallback claro quando não suportado) e **digitação manual**.
   - Decodifica código de barras, SKU, `#ID` / `PROD:id`, `BATCH:id`, número de lote, `CONT:id` e payloads JSON dos QR Codes emitidos pelas etiquetas.
   - Retorna preço oficial via `PricingService`, saldo, alerta de mínimo, validade, lotes FEFO e atalhos para **PDV**, **Entrada/Ajuste**, **Transferência**, **Etiquetas** e **Cadastro**.
   - Trata explicitamente **código duplicado (`ambiguous`)** listando candidatos para seleção e **código desconhecido (`not_found`)** com atalho direto para `/products?barcode=...`.
2. **Motor de Etiquetas 1D + QR Code (`/etiquetas` e `POST /etiquetas/imprimir`):**
   - `App\Services\Inventory\BarcodeGeneratorService`: gerador nativo PHP **Code128B (SVG)** + **QR Code PNG Data URI** via Endroid.
   - `App\Services\Inventory\LabelService` + `App\Http\Controllers\LabelController` + `resources/views/labels/index.blade.php` + `resources/views/labels/sheet.blade.php`.
   - Suporta **Produto**, **Lote (`BATCH:id`)** e **Recipiente Fracionado (`CONT:id`)**, nos formatos **Folha A4 3×7**, **Folha A4 2×5**, **Térmica 50×30 mm** e **Térmica 60×40 mm**, com saída **HTML imprimível**, **PDF (DomPDF)** e **JSON**.
   - **Auditoria Imutável (`App\Models\LabelPrintLog`):** registra operador, unidade, alvo, código, formato, cópias e detecta automaticamente `is_reprint = true` a partir da 2ª emissão; bloqueia `update` e `delete` com `\LogicException`.
3. **Inventário Físico com Aprovação Segregada (`/inventario`):**
   - `App\Models\InventoryCount` (`INV-YYYY-NNNNNN` race-safe), `App\Models\InventoryCountItem`, `App\Services\Inventory\InventoryCountService`, `App\Http\Controllers\InventoryCountController` e views `resources/views/inventory-counts/{index,show}.blade.php`.
   - Escopos **Parcial/Rotativo**, **Por Categoria** e **Completo**.
   - Contagem rápida via scanner (`+1` incremental por leitura) e lançamento manual.
   - Apuração de divergências em quantidade e impacto financeiro (a preço de custo), envio para aprovação (`in_progress` → `awaiting_approval`) e aprovação segregada (`inventory-counts.approve`) dentro de `DB::transaction()` + `lockForUpdate()`, gerando movimentações oficiais idempotentes em `stock_movements` e bloqueando dupla aprovação.
4. **Conversão de Sugestão de Reposição em Pedido de Compra (`POST /stock/reorder-suggestions/convert`):**
   - Tela `resources/views/stock/reorder-suggestions.blade.php` atualizada com colunas de **Em Pedido Aberto**, **Lotes a Vencer (30 dias)**, seleção por checkboxes, ajuste de quantidades, fornecedor fallback opcional e geração automática de `PurchaseOrder` em rascunho agrupado por fornecedor.

---

## 5. Correções Aplicadas

- **`PurchaseOrderController::receive()`:** corrigido IDOR (`$lockedOrder->items()->where('id', ...)->firstOrFail()`), implementada entrada real em `products.stock`, criação de `StockMovement` `'entry'` idempotente e criação/incremento em `InventoryBatch` (`quantity_received` / `quantity_available`).
- **`StockController::store()` e `transfer()` + `resources/views/stock/create.blade.php`:** suporte explícito a `adjustment_direction` (`in` | `out`), validação transacional bloqueando saída/ajuste negativo acima do saldo disponível, criação/incremento de `InventoryBatch` em entradas com lote e validação de saldo sob `lockForUpdate()` em transferências.
- **`StockForecastService`:** `calculateAvgDailyConsumption()` passou a incluir `type='out'`; `suggestPurchaseOrder()` passou a considerar `max(reorder_point, min_stock)`, descontar pedidos abertos (`draft`/`ordered`), contabilizar lotes a vencer em 30 dias e expor `convertToPurchaseOrders()`.
- **`MedicationReservationController`:** adicionado middleware `can:estoque` e corrigido binding do parâmetro `$medicationReservation` em `fulfill`, `administer` e `cancel`.
- **`AppServiceProvider`:** `Gate::define('estoque', ...)` migrado de `hasPermissionTo` para `checkPermissionTo` (evitando exceção `PermissionDoesNotExist` em ambientes sem seeder prévio) e adicionados os 6 novos Gates da Etapa 4.
- **`ProductController::index()`:** adicionado filtro por query string `?barcode=` para integração direta com o Scanner.
- **`resources/views/layouts/adminlte.blade.php`:** corrigido bloco do grupo *Estoque* para aceitar também as novas permissões (`inventory-counts.view`, `labels.print`, `scanner.use`) com `@if ... @endif` balanceado e novos links de submenu (*Inventário Físico*, *Etiquetas*, *Scanner*).

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_230000_create_inventory_counts_and_label_logs_tables.php`
- `database/migrations/2026_12_21_230100_seed_inventory_and_labels_permissions.php`
- `app/Models/InventoryCount.php`
- `app/Models/InventoryCountItem.php`
- `app/Models/LabelPrintLog.php`
- `app/Services/Inventory/BarcodeGeneratorService.php`
- `app/Services/Inventory/ScannerLookupService.php`
- `app/Services/Inventory/LabelService.php`
- `app/Services/Inventory/InventoryCountService.php`
- `app/Http/Controllers/ScannerController.php`
- `app/Http/Controllers/LabelController.php`
- `app/Http/Controllers/InventoryCountController.php`
- `resources/views/labels/index.blade.php`
- `resources/views/labels/sheet.blade.php`
- `resources/views/inventory-counts/index.blade.php`
- `resources/views/inventory-counts/show.blade.php`
- `resources/docs/user-manual/30-estoque-etiquetas-scanner.md`
- `tests/Feature/Inventory/OperationalInventoryScannerLabelsTest.php`
- `docs/modernizacao/evolucao-funcional/etapa4-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Providers/AppServiceProvider.php`
- `app/Http/Controllers/StockController.php`
- `app/Http/Controllers/PurchaseOrderController.php`
- `app/Http/Controllers/MedicationReservationController.php`
- `app/Http/Controllers/ProductController.php`
- `app/Services/StockForecastService.php`
- `routes/web.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/views/scanner.blade.php`
- `resources/views/stock/create.blade.php`
- `resources/views/stock/reorder-suggestions.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `.github/workflows/phase1-ci.yml`

---

## 8. Alterações de Banco de Dados e Migrations

1. **`2026_12_21_230000_create_inventory_counts_and_label_logs_tables.php`:**
   - `inventory_counts` (FKs para `branches`, `categories`, `users`; `count_number` único; índices compostos `branch_id + status` e `started_at`).
   - `inventory_count_items` (FKs para `inventory_counts`, `products`, `inventory_batches`, `users`, `stock_movements`; unicidade por `inventory_count_id + product_id + inventory_batch_id`).
   - `label_print_logs` (FKs para `branches`, `users`, `products`, `inventory_batches`, `inventory_containers`; índice `target_type + code_value` e `printed_at`).
   - Rollback limpo com drop em ordem reversa compatível com MySQL 8.0 InnoDB strict mode.
2. **`2026_12_21_230100_seed_inventory_and_labels_permissions.php`:**
   - Cadastra e atribui às roles adequadas as 6 permissões: `inventory-counts.view`, `inventory-counts.create`, `inventory-counts.approve`, `labels.print`, `scanner.use`, `stock.reorder.convert`.
   - Rollback reversível remove as permissões e limpa cache Spatie.

**Validação de migração:** `migrate --force` → `migrate:rollback --step=2 --force` → `migrate --force` validada em cópia isolada SQLite local, e `migrate:fresh` → `migrate:rollback --step=9` → `migrate` validada em **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** no CI Run #42.

---

## 9. Regras de Negócio Aplicadas

- Preço exibido no Scanner e nas Etiquetas vem sempre do motor único `PricingService`.
- Leitura de código duplicado nunca seleciona produto arbitrariamente: devolve `ambiguous` para escolha explícita do operador.
- Toda emissão/reimpressão de etiqueta gera registro imutável em `label_print_logs`, marcando `is_reprint = true` automaticamente a partir da 2ª impressão.
- Aprovação de inventário físico é segregada (`inventory-counts.approve`), transacional, gera `StockMovement` oficial somente para itens divergentes e bloqueia reaplicação duplicada.
- Recebimento de pedido de compra valida que cada item pertence ao pedido recebido (anti-IDOR), atualiza saldo, grava `StockMovement` `'entry'` idempotente e alimenta `InventoryBatch`.
- Ajustes negativos e transferências não podem ultrapassar o saldo disponível em estoque.
- Sugestão de reposição considera saídas `'out'`, `min_stock`, desconta pedidos de compra em aberto e agrupa a geração de novos pedidos por fornecedor.

---

## 10. Segurança e Permissões

- **Novas permissões RBAC:** `inventory-counts.view`, `inventory-counts.create`, `inventory-counts.approve`, `labels.print`, `scanner.use`, `stock.reorder.convert`.
- **Segregação de função:** operador com `inventory-counts.create` (sem `inventory-counts.approve`) recebe `403` ao tentar aprovar um inventário.
- **Isolamento por filial:** usuários escopados a uma filial recebem `403` ao tentar visualizar, contar, submeter ou aprovar sessões de inventário de outra filial.
- **Correção de IDOR:** `PurchaseOrderController::receive()` restringe itens estritamente a `$lockedOrder->items()`.
- **Correção de autorização:** `MedicationReservationController` protegido com `can:estoque`.
- **Zero exposição de dados clínicos** nas telas de estoque, etiquetas, scanner ou inventário.
- **Eliminação de CDN externo inseguro** na tela de scanner (`unpkg.com/html5-qrcode` removido).

---

## 11. Testes Automatizados Criados e Executados

- **Novo arquivo de teste:** `tests/Feature/Inventory/OperationalInventoryScannerLabelsTest.php` (**8 testes** cobrindo todos os fluxos, permissões, isolamento por filial, IDOR, imutabilidade, SVG+QR+PDF e renderização de views).
- **Execução local consolidada (SQLite `:memory:`, PHP 8.4.27):**
  - `OperationalInventoryScannerLabelsTest` (8) + `PdvAndCashSessionTest` (11) + `TutorCrmAndAccountTest` (5) + `CommercialPricingTest` (6) + `NavigationBackAnd3dVisibilityTest` (3) = **33 testes, 387 asserções, 0 erros, 0 falhas, 0 depreciações**.
- **CI GitHub Actions — Run #42 (`e6f453a`):**
  - URL: https://github.com/osmair36/vetessence/actions/runs/50940244279
  - Job **Testes (PHP 8.4 + SQLite)**: `success` (Fases 1, 3, 4, 5 + Node SW, 7, Evolução Etapas 1–4, `composer audit` com 0 advisories, `npm audit`, build portal).
  - Job **Testes (PHP 8.4 + MySQL 8.0 InnoDB)**: `success` (migrations fresh/rollback `--step=9`/up em strict SQL mode InnoDB + Fases 1, 3, 4, 5, 7 + Evolução Etapas 1–4).

---

## 12. Validação Manual / Visual / Interface

Verificação end-to-end executada em **Google Chrome headless via Playwright** sobre base SQLite isolada (`scratch/inventory_etapa4_verify.sqlite`, sem alterar `database/database.sqlite`):
- Fluxos exercitados de ponta a ponta: login admin → `/etiquetas` (preview Code128B SVG + QR PNG) → geração de folha HTML com 3 cópias (verificado `svg=3`, `qr=3`, `Registro #1 (1ª Emissão)`) → `/scanner` (busca `#120`, card completo com preço oficial, saldo, histórico de sessão e 5 atalhos) → `/inventario` (abertura `INV-2026-000001` → lançamento manual → envio para aprovação → aprovação gerando movimentação oficial `#1`) → `/stock/reorder-suggestions` → mobile `390×844` em `/scanner`.
- **Resultados:** `consoleErrors = 0`, `pageErrors = 0`, `httpErrors = 0`.
- **Ajuste visual capturado na revisão das screenshots:** removida classe `table-bordered` da tabela de `reorder-suggestions.blade.php` para evitar paginação automática do DataTables ocultando checkboxes da página 2+ durante o submit do formulário.

---

## 13. Compatibilidade com SQLite e MySQL

- 100% validado em **SQLite** (local + CI) e **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** (CI Run #42), incluindo `migrate:fresh`, `migrate:rollback --step=9` e `migrate`, além de todas as consultas agregadas (`GROUP BY` compatível com `ONLY_FULL_GROUP_BY`) e travas `lockForUpdate()`.

---

## 14. Regressão dos Módulos Existentes

- Zero regressões detectadas nas suítes consolidadas de todas as Fases anteriores (Fases 1, 3, 4, 5, 7) e nas Etapas 1, 2 e 3 da Evolução Funcional, tanto em SQLite quanto em MySQL 8.0 InnoDB.

---

## 15. Documentação Atualizada

- Novo manual do usuário: `resources/docs/user-manual/30-estoque-etiquetas-scanner.md`.
- Índices atualizados: `resources/docs/user-manual/index.md` e `resources/docs/technical-manual/index.md`.
- Relatório técnico: `docs/modernizacao/evolucao-funcional/etapa4-relatorio.md`.

---

## 16. Limitações Conhecidas

- Leitura por câmera depende do suporte do navegador à API nativa `BarcodeDetector` (Chrome/Edge desktop e Android) e de contexto seguro (`HTTPS` ou `localhost`); em navegadores sem suporte (ex.: Safari/Firefox sem polyfill), o usuário conta com leitor USB (emulação de teclado) e digitação manual imediatamente disponíveis.
- Impressão térmica direta via USB/ESC-POS sem diálogo do navegador não faz parte do escopo web: as etiquetas térmicas `50×30 mm` e `60×40 mm` são entregues em folha HTML e PDF com dimensões exatas para o driver de impressão do sistema operacional.
- O arquivo `database/database.sqlite` local de produção/demo não foi modificado (todos os testes locais rodaram em `:memory:` ou cópia isolada em `scratch/`).

---

## 17. Riscos Residuais

- **Baixo:** produtos sem `supplier_id` cadastrado exigem seleção de um fornecedor padrão na tela de Sugestão de Reposição para conversão em Pedido de Compra (comportamento validado e informado por mensagem clara de validação).
- **Baixo:** calibração fina de margens em modelos específicos de impressoras térmicas físicas (Zebra/Elgin/Argox) deve ser validada na homologação em hardware real do cliente.

---

## 18. Commits, Branch e CI

- **Branch de trabalho:** `feature/evolution-functional-project`
- **Branch `main`:** `06740425da3379c299508b1d8ffecc3b61638dfb` (inalterada, sem merge)
- **Commit principal Etapa 4:** `e6f453a3465166ec5704acfb81ba7c60f038946a` (`feat(inventory): implement Etapa 4 operational stock, Code128/QR labels, scanner and physical inventory counts`)
- **CI GitHub Actions Run #42 (100% verde — SQLite + MySQL 8.0 InnoDB):** https://github.com/osmair36/vetessence/actions/runs/50940244279

---

## 19. Critérios de Aceite da Etapa 4

| Critério | Status |
|---|---|
| Scanner funcional (USB + câmera nativa + manual) para produtos, lotes e fracionados | Atendido e validado |
| Tratamento seguro de código duplicado (ambíguo) e código desconhecido | Atendido e validado |
| Etiquetas 1D Code128 SVG + QR Code PNG em formatos A4 e térmicos (HTML + PDF) | Atendido e validado |
| Log imutável de impressão/reimpressão de etiquetas (`label_print_logs`) | Atendido e validado |
| Inventário físico com escopos parcial/categoria/completo e contagem scanner + manual | Atendido e validado |
| Aprovação segregada de inventário gerando `StockMovement` oficial idempotente | Atendido e validado |
| Correções operacionais (`PurchaseOrder::receive` + anti-IDOR, `StockController`, `StockForecastService`, `MedicationReservationController`) | Atendido e validado |
| Conversão de sugestão de reposição em Pedido de Compra agrupado por fornecedor | Atendido e validado |
| Testes PHPUnit + CI SQLite e MySQL 8.0 InnoDB 100% verdes + validação Playwright | Atendido e validado |
| `main` intacta, sem merge, sem deploy e sem release | Atendido e confirmado |

---

## 20. Próximo Passo Proposto

Aguardar **aprovação humana explícita** para encerrar a Etapa 4 e autorizar o início da **Etapa 5 — Agenda Consolidada da Equipe e Recursos** (conforme planejamento em `docs/modernizacao/evolucao-funcional/03-plano-etapas.md`).
