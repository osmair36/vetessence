# Módulo 27 — Frente de Caixa Expressa (PDV) e Controle de Caixa

Guia operacional completo para utilização do **PDV Expresso** (`/pdv`) e do **Controle de Caixas e Turnos** (`/caixa`) no Amigo Bicho.

---

## 1. Acesso e Permissões

O acesso ao PDV e às operações de caixa é controlado por permissões granulares (RBAC / Spatie):

| Permissão | O que libera | Perfis padrão |
|-----------|-------------|---------------|
| `pdv.access` | Abrir o PDV, consultar catálogo e realizar vendas | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `pdv.discount` | Aplicar descontos na venda (com registro obrigatório de autorizador e motivo) | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `pdv.cancel` | Cancelar faturas pendentes/não pagas | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `pdv.refund` | Estornar faturas pagas (total ou parcial), com devolução ao estoque e reversão de comissões | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `cash-register.open` | Abrir um turno de caixa (sessão) com fundo de troco | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `cash-register.supply` | Registrar reforço / suprimento de caixa | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `cash-register.bleed` | Registrar sangria (retirada de numerário do caixa) | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `cash-register.close` | Fechar turno de caixa com conferência por meio de pagamento | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `cash-register.reports` | Consultar histórico de turnos, relatórios de fechamento e impressão/PDF | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |

> **Isolamento multi-filial:** cada operador visualiza e movimenta apenas os caixas e turnos da sua unidade (`branch_id`).

---

## 2. Abertura de Caixa (Turno)

Antes de iniciar vendas no balcão (ou diretamente pela barra superior do `/pdv` clicando em **Abrir Caixa**):

1. Acesse **Financeiro → Caixa / Turnos** (`/caixa`) ou clique em **Abrir Caixa** no topo do `/pdv`.
2. Selecione o terminal de caixa (ex.: *Caixa Principal*). Caso ainda não haja terminal cadastrado, um administrador pode criar novos caixas em `/caixa`.
3. Informe o **Fundo de Troco (Saldo Inicial)** em dinheiro e, opcionalmente, observações de abertura.
4. Clique em **Confirmar Abertura**.

**Regras de integridade:**
- Um mesmo terminal de caixa não pode ter dois turnos abertos simultaneamente.
- Um mesmo operador não pode manter dois turnos abertos ao mesmo tempo.

---

## 3. Operação da Frente de Caixa Expressa (`/pdv`)

### 3.1 Busca Rápida e Atalhos de Teclado

| Atalho | Ação |
|--------|------|
| `F2` | Foca a **Busca Rápida no Catálogo** (pesquisa por nome, SKU, código de barras, categoria ou código interno `#ID`) |
| `F4` | Foca o campo de **Código de Barras / SKU** (compatível com leitor USB em modo teclado — adiciona automaticamente ao ler `Enter`) |
| `F8` | Aciona **Finalizar Venda** |
| `Esc` | Limpa a busca e fecha modais abertos no PDV |

- **Abas rápidas:** *Favoritos* (mais vendidos nos últimos 90 dias), *Produtos*, *Serviços* e filtro por *Categoria*.
- **Indicadores visuais:** estoque disponível em tempo real e alertas de validade (*Vencendo em breve* / *Vencido — bloqueado*).

### 3.2 Identificação de Tutor e Pet (Opcional)

- É possível registrar **venda balcão anônima** (sem tutor vinculado) ou selecionar um **Tutor** e, opcionalmente, o **Pet**.
- Quando um pet é selecionado, serviços configurados com tabela por espécie/porte (`ServicePriceTier`) têm o valor recalculado automaticamente no servidor.
- **Privacidade:** a busca de tutor no PDV exibe apenas nome, telefone e dados básicos dos pets — nenhum dado clínico (prontuários, diagnósticos ou exames) é exposto no balcão.

### 3.3 Segurança de Preços, Estoque e Validade

- Todos os preços são **recalculados no servidor** no momento do fechamento — valores adulterados no navegador são ignorados.
- Produtos com **estoque insuficiente** ou **vencidos** (por `expiration_date` ou lote `InventoryBatch` sem saldo válido) têm a venda bloqueada automaticamente.
- Descontos exigem a permissão `pdv.discount` e registram automaticamente o operador autorizador (`discount_authorized_by`) e o motivo (`discount_reason`).

### 3.4 Pagamento Misto, Parcelamento e Troco

- É possível combinar **múltiplas formas de pagamento** na mesma venda (ex.: parte em *Dinheiro* + parte em *PIX* + parte em *Cartão de Crédito*).
- A soma exata das parcelas (validada em centavos inteiros no servidor) deve ser igual ao total líquido da venda.
- Para **Cartão de Crédito**, informe o número de parcelas (`1x` a `12x`), NSU e bandeira (opcionais).
- Para **Dinheiro**, informe o valor recebido para cálculo automático de **troco**.
- **Pagamentos via Gateway (SmartPOS / Mercado Pago / PIX dinâmico):** quando iniciados via gateway, a fatura permanece como `pending` até confirmação real do provedor — nunca é marcada como paga antes da confirmação. Se a chamada ao gateway falhar, toda a operação sofre rollback (sem baixar estoque e sem gerar fatura fantasma).
- **Proteção contra duplo clique:** cada venda envia uma chave de idempotência (`idempotency_key`), evitando duplicidade de fatura, baixa dupla de estoque ou comissão duplicada.

---

## 4. Suprimento, Sangria e Fechamento de Caixa

Na barra superior do PDV ou na tela de detalhes do turno (**Financeiro → Caixa / Turnos → Detalhes**):

- **Suprimento (Reforço):** registra entrada manual de dinheiro na gaveta com justificativa obrigatória.
- **Sangria (Retirada):** exige permissão `cash-register.bleed`, valida que o valor não excede o dinheiro efetivamente disponível na gaveta e exige justificativa obrigatória.
- **Fechamento de Caixa:**
  1. Exibe o resumo calculado pelo sistema por forma de pagamento (*Dinheiro esperado na gaveta*, *PIX*, *Débito*, *Crédito*, *Outros*, *Suprimentos*, *Sangrias* e *Estornos*).
  2. O operador informa o **Valor Contado em Dinheiro** na gaveta.
  3. Caso exista diferença (sobra ou falta), o campo **Justificativa de Divergência** torna-se obrigatório e o sistema registra automaticamente a movimentação de ajuste auditável.
  4. Após o fechamento, o turno torna-se imutável e disponibiliza o **Relatório de Fechamento** para impressão ou exportação em PDF (`/caixa/{sessao}/pdf`).

---

## 5. Cancelamento e Estorno (Total ou Parcial)

O Amigo Bicho **não permite exclusão destrutiva** de faturas pagas ou com movimentação financeira, preservando integralmente a trilha de auditoria:

- **Fatura Pendente (não paga):** pode ser cancelada (permissão `pdv.cancel`) mediante motivo obrigatório.
- **Fatura Paga (total ou parcial):** na tela da fatura (**Financeiro → Faturas → Visualizar**), usuários com permissão `pdv.refund` podem registrar **Estorno Total ou Devolução Parcial de Itens**:
  - Selecione o tipo (*Total* ou *Parcial* com as quantidades devolvidas por item), o meio de devolução e o motivo obrigatório.
  - O sistema gera o registro imutável em `invoice_refunds` / `invoice_refund_items`.
  - **Estoque:** devolve automaticamente os itens de produto ao estoque (via `FractionalInventoryService` para fracionados ou `StockMovement` de entrada para unitários).
  - **Comissões:** reverte de forma proporcional e auditável os lançamentos de `commission_logs` preservando o histórico original (`reversed_at`, `reversed_by`, `reversal_reason`).
  - **Caixa:** quando devolvido em dinheiro com turno aberto, registra automaticamente a saída `refund_out` no caixa.
  - **Fiscal:** quando há NFC-e/NFS-e emitida vinculada à fatura, registra a pendência de cancelamento fiscal para acompanhamento da equipe.
