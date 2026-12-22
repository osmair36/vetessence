# Módulo 29 — Políticas Comerciais e Gestão Avançada de Preços

Guia operacional do motor central de precificação e do painel **Políticas de Preços** (`/precos`) no Amigo Bicho.

---

## 1. Permissões e Alçadas de Desconto

| Permissão | O que libera | Perfis padrão |
|-----------|--------------|---------------|
| `pricing.view` | Visualizar tabelas, promoções, grupos, histórico e simular preços | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro, Recepção |
| `pricing.manage` | Criar, ativar/pausar e excluir tabelas de preços, itens, promoções e grupos de clientes | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `pricing.bulk-adjust` | Simular e aplicar reajustes de preço em lote com justificativa e histórico imutável | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |
| `pricing.discount.tier1` | Teto de desconto de até **10%** (quando `pdv.discount` estiver habilitada) | Recepção (com `pdv.discount`) |
| `pricing.discount.tier2` | Teto de desconto de até **25%** | Supervisão / Gerência |
| `pricing.discount.unlimited` | Desconto sem teto percentual (até 100%) com auditoria em `discount_authorizations` | Super Admin, Admin, Admin Unidade, Super Financeiro, Financeiro |

---

## 2. Motor Central Único e Ordem de Precedência

Todos os canais (**PDV**, **Faturas**, **Loja Pública**, **Pedidos Online** e **Portal do Tutor**) consultam o mesmo `PricingService` no servidor, seguindo uma ordem determinística:

1. **Preço Base de Catálogo:** produto (`sale_price` ou `fractional_sale_price`) ou serviço (`ServicePriceTier` por espécie+porte → espécie → `Service.price`).
2. **Tabela de Preço Vigente mais Específica:** `Convênio ativo` > `Grupo de Clientes` > `Filial` > `Canal` > `Geral` (respeitando `is_active`, vigência `starts_at`/`ends_at`, quantidade mínima e espécie/porte). Tabelas expiradas ou futuras são ignoradas automaticamente.
3. **Promoção Comercial Vigente:** preço fixo promocional, desconto percentual, desconto fixo em R$ ou desconto por quantidade (`min_quantity`), por produto, serviço ou categoria. **Regra anti-empilhamento:** promoções marcadas como *Exclusiva* (`stackable = false`) impedem acumulação com outras promoções e com descontos automáticos de grupo.
4. **Desconto Padrão de Grupo de Clientes:** aplicado apenas se nenhuma promoção exclusiva tiver bloqueado o empilhamento.
5. **Segurança:** o valor final nunca é negativo (`>= R$ 0,00`), é arredondado em centavos e gravado em `invoice_items.pricing_rule_source` para rastreabilidade histórica.

---

## 3. Operação do Painel (`/precos`)

Acesse **Financeiro → Políticas de Preços** (`/precos`):
- **Aba Tabelas de Preços:** crie tabelas nomeadas por escopo/canal/vigência e cadastre preços diferenciados por produto, serviço, quantidade mínima e espécie/porte.
- **Aba Promoções & Descontos:** configure campanhas promocionais com vigência inicial/final, quantidade mínima, canal e controle de exclusividade (*Acumulável* vs *Exclusiva*).
- **Aba Grupos de Clientes:** organize tutores em grupos comerciais (ex.: *Clientes VIP*, *Criadores*) com desconto padrão e vinculação a tabelas específicas.
- **Aba Reajuste em Lote:** simule reajustes percentuais ou em valor fixo por categoria (com arredondamento exato, `,05`, `,10`, `,90` ou `,99`) **antes** de aplicar. Ao confirmar com justificativa obrigatória, todos os itens alterados são gravados no histórico imutável (`price_histories`) sem alterar faturas antigas.
- **Aba Histórico & Alçadas:** consulte a trilha imutável de alterações de preço e todas as autorizações de desconto registradas.
- **Faixas de Preço de Serviços (`ServicePriceTier`):** também podem ser editadas diretamente no modal de **Cadastro de Serviços** (`/services`).
