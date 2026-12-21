# Módulo 28 — CRM e Conta-Corrente do Tutor

Guia operacional do painel **CRM & Carteira de Tutores** (`/crm`), da **Conta-Corrente do Tutor** e do **Extrato Financeiro Consolidado** (`/tutors/{tutor}/extrato`) no Amigo Bicho.

---

## 1. Permissões e Segregação

| Permissão | O que libera | Perfis padrão |
|-----------|--------------|---------------|
| `crm.view` | Acessar o painel **CRM / Carteira** (`/crm`), indicadores comerciais e filtros | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `crm.contacts.create` | Registrar interações comerciais e agendamentos de follow-up na ficha do tutor | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `crm.segments.manage` | Criar e excluir segmentos comerciais salvos | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `tutor-account.view` | Consultar saldo derivado e extrato consolidado do tutor | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `tutor-account.credit` | Lançar crédito antecipado e receber quitação parcial/total de débito | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `tutor-account.debit` | Autorizar débito em conta-corrente (inclusive no PDV) com justificativa obrigatória | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `tutor-account.adjust` | Lançar ajustes compensatórios manuais com justificativa obrigatória | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |

> **Privacidade Clínica e LGPD:** O módulo CRM opera **exclusivamente sobre dados comerciais e financeiros**. Prontuários, exames, prescrições e diagnósticos nunca são exibidos nem utilizados como filtro de segmentação. Preferências de comunicação e recusas (opt-out) de WhatsApp, E-mail, SMS e Marketing são preservadas em toda edição cadastral.

---

## 2. Conta-Corrente do Tutor (Livro de Lançamentos Imutável)

O saldo da conta-corrente é **sempre derivado da soma exata dos lançamentos registrados** (`tutor_account_entries`) — nunca é um número editável manualmente. Lançamentos gravados são imutáveis (não podem ser alterados nem excluídos); eventuais correções são feitas via **Ajuste Compensatório** auditado.

### Operações disponíveis (na Ficha do Tutor ou em `/tutors/{tutor}/extrato`):
- **Lançar Crédito Antecipado (`tutor-account.credit`):** registra valores pagos antecipadamente pelo tutor (em dinheiro, PIX, cartão ou transferência). Se o operador tiver um turno de caixa aberto, o recebimento também é contabilizado no caixa.
- **Uso de Crédito no PDV (`/pdv`):** ao selecionar um tutor no PDV, o saldo de crédito disponível aparece ao lado do telefone. Basta escolher a forma de pagamento **Crédito do Tutor (CC)** (única ou combinada com PIX/Dinheiro/Cartão). O sistema bloqueia automaticamente uso acima do saldo disponível e serializa requisições concorrentes com lock transacional.
- **Autorizar Débito (`tutor-account.debit`):** permite registrar venda ou acordo em conta-corrente mediante justificativa obrigatória e registro automático do autorizador.
- **Quitar Débito (`tutor-account.credit`):** permite quitação parcial ou total do saldo devedor com integração ao caixa aberto.
- **Estorno em Crédito (`pdv.refund`):** ao estornar uma fatura paga com tutor vinculado, é possível escolher *Converter em Crédito na Conta-Corrente do Tutor* em vez de devolver dinheiro da gaveta.
- **Ajuste Compensatório (`tutor-account.adjust`):** registra ajuste a crédito ou a débito com justificativa obrigatória para auditoria.

---

## 3. Extrato Financeiro Consolidado

Acessível na aba **Extrato & Conta-Corrente** da ficha do tutor ou diretamente em **Extrato Completo** (`/tutors/{tutor}/extrato`):

- Reúne em uma única linha do tempo: **Faturas / Vendas**, **Pagamentos** (inclusive divididos/parcelados), **Lançamentos da Conta-Corrente** (com saldo após cada lançamento) e **Estornos / Devoluções**.
- **Filtros disponíveis:** período (*De / Até*), *Pet*, *Categoria de produto/serviço*, *Unidade/Filial*, *Situação* e *Tipo de evento*.

---

## 4. Painel CRM, Indicadores Comerciais e Contatos

Acesse **Cadastros → CRM / Carteira** (`/crm`):

- **Indicadores da Carteira:** total de tutores, clientes recorrentes (`2+` compras ativas), inativos (configurável em dias, padrão `90` dias), tutores com pendências, total de créditos e débitos em conta-corrente e tutores com opt-in WhatsApp.
- **Indicadores Individuais na Ficha do Tutor:** total gasto histórico, gasto no período, ticket médio, última compra, frequência média entre compras, produtos mais comprados e serviços mais contratados.
- **Segmentos Comerciais Salvos:** combine filtros comerciais (situação, inatividade, gasto mínimo, pendências, crédito, opt-in WhatsApp/E-mail/Marketing) e clique em **Salvar Segmento Atual** para reutilização rápida. **O sistema não realiza disparos automáticos de campanha a partir de segmentos.**
- **Interações Comerciais (Aba *CRM & Contatos*):** registre ligações, contatos via WhatsApp, atendimentos de balcão, orçamentos, follow-ups e data de próximo retorno, mantendo o relacionamento comercial separado do prontuário clínico.
