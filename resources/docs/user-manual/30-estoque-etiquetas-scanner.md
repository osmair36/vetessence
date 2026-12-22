# Estoque Operacional, Etiquetas e Scanner

Módulo operacional de inventário físico, emissão de etiquetas (código de barras 1D Code128 + QR Code), scanner unificado (leitor USB, câmera ou digitação manual) e reposição automatizada integrada a pedidos de compra.

## Acesso

Menu lateral **Estoque**:
- **Inventário Físico** (`/inventario`) — permissão `inventory-counts.view`
- **Etiquetas** (`/etiquetas`) — permissão `labels.print`
- **Scanner** (`/scanner`) — permissão `scanner.use`
- **Sugestão de Reposição** (`/stock/reorder-suggestions`) — permissão `stock.forecast` / `stock.reorder.convert`

---

## 1. Scanner Operacional (`/scanner`)

Permite identificar rapidamente **produtos** (código de barras, SKU ou `#ID`), **lotes** (`BATCH:id` ou número do lote) e **recipientes fracionados** (`CONT:id`), inclusive lendo QR Codes JSON emitidos pelo módulo de etiquetas.

### Modos de leitura
1. **Leitor USB (emulação de teclado):** basta deixar o cursor no campo principal e bipar o código; a busca dispara automaticamente no `Enter`.
2. **Câmera nativa do navegador:** botão **Ativar Câmera** usando a API nativa `BarcodeDetector` (sem dependência de CDN externo). Em navegadores sem suporte, o sistema orienta o uso de leitor USB ou digitação manual.
3. **Digitação manual:** digite o código de barras, SKU, `#ID`, `BATCH:id` ou `CONT:id` e clique em **Buscar**.

### Tratamento de exceções
- **Código exato:** exibe preço vigente (via `PricingService`), saldo em estoque, alerta de estoque mínimo, validade, lotes ativos (FEFO) e atalhos diretos para **PDV**, **Entrada/Ajuste**, **Transferência**, **Etiquetas** e **Cadastro**.
- **Código duplicado (ambíguo):** exibe todos os produtos candidatos para seleção segura pelo operador.
- **Código desconhecido:** exibe alerta e atalho direto para pesquisar/cadastrar o produto em `/products?barcode=...`.

---

## 2. Central de Etiquetas (`/etiquetas`)

Gera etiquetas com **código de barras 1D (Code128B SVG nativo)** e **QR Code (PNG Data URI)** para:
- **Produtos** do catálogo (preço resolvido oficialmente pelo `PricingService`).
- **Lotes específicos** (`BATCH:id`, exibindo número do lote e validade).
- **Recipientes fracionados** (`CONT:id`, exibindo identificador, lote e validade após abertura).

### Formatos suportados
- Folha A4 `3×7` (21 etiquetas — 63,5 × 38,1 mm)
- Folha A4 Grande `2×5` (10 etiquetas — 95 × 54 mm)
- Etiqueta Térmica `50 × 30 mm`
- Etiqueta Térmica `60 × 40 mm`

### Saídas e Auditoria Imutável
- **Gerar Folha para Impressão:** abre folha HTML pronta para impressão direta.
- **Baixar PDF:** gera arquivo PDF no formato A4 ou térmico exato.
- **Auditoria Imutável (`label_print_logs`):** toda emissão registra operador, unidade, item, código, formato, cópias e marca automaticamente **Reimpressão** a partir da segunda emissão do mesmo alvo/código. Os logs não podem ser editados nem excluídos.

---

## 3. Inventário Físico e Aprovação Segregada (`/inventario`)

Fluxo completo de conferência de estoque com segregação de funções:

1. **Iniciar sessão (`inventory-counts.create`):** escolha escopo **Parcial/Rotativo**, **Por Categoria** ou **Completo** (`INV-YYYY-NNNNNN`).
2. **Conferir itens:**
   - **Scanner (+1):** cada bip soma `+1` automaticamente no item conferido.
   - **Lançamento manual:** selecione o produto e informe a quantidade física total encontrada.
3. **Apuração de divergências:** a tabela destaca sobras e faltas em quantidade e valor a preço de custo.
4. **Enviar para aprovação:** trava novas contagens e altera o status para **Aguardando Aprovação**.
5. **Aprovar e Aplicar (`inventory-counts.approve`):** apenas usuários autorizados (ex.: Super Admin / Gerente) podem aprovar. A aprovação é transacional e idempotente, gerando movimentações oficiais em `stock_movements` (com referência `INV-...`) apenas para os itens com divergência e atualizando o saldo do produto.

---

## 4. Reposição Inteligente e Correções Operacionais

- **Sugestão de Reposição (`/stock/reorder-suggestions`):** considera consumo diário real (incluindo saídas `'out'` do PDV e atendimentos), compara com `max(ponto_reposicao, estoque_minimo)`, desconta quantidades já em pedidos de compra abertos (`draft`/`ordered`), sinaliza lotes a vencer em 30 dias e permite **Gerar Pedido(s) de Compra em Rascunho** agrupados por fornecedor em um clique.
- **Recebimento de Pedido de Compra:** dá entrada real no saldo do produto, cria movimentação oficial `'entry'` idempotente, cria/incrementa o `InventoryBatch` (lote/validade) e bloqueia itens pertencentes a outro pedido.
- **Ajustes Manuais (`/stock/adjust`):** permite escolher explicitamente a direção **Entrada (+)** ou **Saída (−)** em ajustes, validando saldo insuficiente para evitar estoque negativo silencioso.
- **Transferências entre Unidades:** valida quantidade contra o saldo disponível sob lock transacional.
