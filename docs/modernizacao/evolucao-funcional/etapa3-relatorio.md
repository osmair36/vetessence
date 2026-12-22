# Relatório Técnico — Etapa 3: Políticas Comerciais e Gestão Avançada de Preços

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 3 de 6 — Políticas Comerciais e Gestão Avançada de Preços  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `0674042` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Unificar a precificação do Amigo Bicho sob um **serviço central único (`PricingService`)** com precedência explícita, utilizado em todos os canais (PDV, Faturas, Loja Pública, Pedidos Online e Portal do Tutor), entregando:
- Tabelas de preços nomeadas (por convênio, grupo de clientes, filial, canal e geral) com vigência inicial/final;
- Promoções comerciais e regras de desconto (preço fixo, %, valor fixo e por quantidade/categoria) com bloqueio contra empilhamento incompatível;
- Grupos de clientes comerciais;
- Alçadas de desconto por perfil com auditoria (`discount_authorizations`);
- Reajuste de preços em lote com simulação prévia sem efeito colateral e histórico imutável (`price_histories`);
- Correção completa de `ConvenioService` e exposição da gestão de `ServicePriceTier` na UI (`ServiceForm`).

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/01-matriz-funcionalidades.md`), foram mapeadas as seguintes lacunas na Frente 3:
1. Precificação dispersa entre PDV, Faturas e `OnlineCatalogService` (sem motor único).
2. Inexistência de tabelas de preços nomeadas, preços por filial/grupo/canal, promoções com vigência, grupos de clientes, alçadas percentuais de desconto, reajuste em lote e histórico imutável de preços.
3. **`ConvenioService` incompleto:** não validava `Convenio.is_active`, `Convenio.start_date/end_date`, `ConvenioSubscription.start_date` futura, `ConvenioCoverageRule.annual_limit` nem `requires_pre_authorization` / `pre_authorization_required`.
4. **Bug UI em `ServiceForm`:** `ServiceController::create/edit` redirecionavam para `services.index`, onde `ServiceForm` Livewire não possuía campos para editar `ServicePriceTier`, deixando o recurso inacessível pela interface.

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- `Product` (`sale_price`, `fractional_sale_price`), `Service` (`price`), `ServicePriceTier` (`species`, `size`, `price`).
- `Convenio`, `ConvenioSubscription`, `ConvenioCoverageRule`.
- `InvoiceItem.pricing_rule_source` (preparada na Etapa 1).
- `OnlineCatalogService` (mantido como façade delegando ao `PricingService`, preservando 100% de retrocompatibilidade com Loja Pública, Pedidos Online e Portal do Tutor).
- `PdvCheckoutService`, Spatie RBAC, `BranchContext`, AdminLTE 3D e botão `Voltar` global.

---

## 4. Novas Funcionalidades Implementadas

1. **Motor Central Único (`App\Services\Pricing\PricingService`):**
   - Precedência determinística documentada e testada:
     1. Preço base de catálogo (`Product.sale_price`/`fractional_sale_price` ou `ServicePriceTier` → `Service.price`).
     2. Tabela de preço vigente mais específica (`Convênio ativo` > `Grupo de Clientes` > `Filial` > `Canal` > `Geral`, respeitando `is_active`, vigência `starts_at`/`ends_at`, canal, filial, quantidade mínima e espécie/porte).
     3. Promoção comercial vigente (`fixed_price`, `percent_discount`, `fixed_discount`, `quantity_tier`) por produto, serviço, categoria ou catálogo, com **regra anti-empilhamento** (`stackable = false` bloqueia outras promoções e descontos automáticos de grupo, retornando `blocked_promotions` no rastreamento).
     4. Desconto padrão do Grupo de Clientes (apenas quando não bloqueado por promoção exclusiva).
     5. Arredondamento em centavos e piso mínimo `R$ 0,00`.
   - Avaliação de alçadas percentuais por perfil (`evaluateDiscountLimit`: Tier 1 até 10%, Tier 2 até 25%, Ilimitado até 100%) e gravação de auditoria em `discount_authorizations`.
2. **Reajuste em Lote com Simulação (`App\Services\Pricing\BulkPriceAdjustmentService`):**
   - `simulate()`: pré-visualiza todos os produtos ou serviços afetados por categoria, modo (% ou R$ fixo) e arredondamento (`none`, `0.05`, `0.10`, `0.90`, `0.99`) **sem alterar o banco**.
   - `apply()`: executa dentro de `DB::transaction()` com `lockForUpdate()`, exige justificativa obrigatória e grava `PriceHistory` imutável (com `batch_uuid` compartilhado), preservando integralmente faturas históricas.
3. **Painel de Gestão de Políticas Comerciais (`/precos` — `PricingController` + `resources/views/pricing/index.blade.php`):**
   - 5 abas operacionais: *Tabelas de Preços*, *Promoções & Descontos*, *Grupos de Clientes*, *Reajuste em Lote* e *Histórico & Alçadas*, além do endpoint de simulação ao vivo `POST /precos/simular-item`.
   - Item **Políticas de Preços** adicionado ao submenu *Financeiro* da sidebar 3D.

---

## 5. Correções Aplicadas

- **`App\Services\ConvenioService`:** passou a validar `Convenio.is_active`, `Convenio.start_date/end_date`, `ConvenioSubscription.is_active` e `start_date/end_date`, `requires_pre_authorization` / `pre_authorization_required`, `max_value` por item e `annual_limit` (contagem anual de utilizações por regra), com clamp `total >= 0`.
- **`App\Livewire\ServiceForm` + `resources/views/livewire/service-form.blade.php`:** adicionada seção completa para adicionar/editar/remover faixas `ServicePriceTier` (espécie + porte + preço) no próprio modal de serviços, além de gravação automática de `PriceHistory` ao alterar o preço base do serviço.
- **`App\Services\Pdv\PdvCheckoutService` + `App\Services\OnlineOrders\OnlineCatalogService`:** unificados sobre o `PricingService` central, eliminando divergências de preço entre PDV, Loja Pública, Pedidos Online e Portal.

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_220000_create_commercial_pricing_tables.php`
- `database/migrations/2026_12_21_220100_seed_pricing_permissions.php`
- `app/Models/CustomerGroup.php`
- `app/Models/PriceTable.php`
- `app/Models/PriceTableItem.php`
- `app/Models/CommercialPromotion.php`
- `app/Models/PriceHistory.php`
- `app/Models/DiscountAuthorization.php`
- `app/Services/Pricing/PricingService.php`
- `app/Services/Pricing/BulkPriceAdjustmentService.php`
- `app/Http/Controllers/PricingController.php`
- `resources/views/pricing/index.blade.php`
- `resources/docs/user-manual/29-politicas-de-precos.md`
- `tests/Feature/Pricing/CommercialPricingTest.php`
- `docs/modernizacao/evolucao-funcional/etapa3-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Models/Tutor.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/Pdv/PdvCheckoutService.php`
- `app/Services/OnlineOrders/OnlineCatalogService.php`
- `app/Services/ConvenioService.php`
- `app/Livewire/ServiceForm.php`
- `resources/views/livewire/service-form.blade.php`
- `routes/web.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `tests/Feature/Pdv/PdvAndCashSessionTest.php`
- `.github/workflows/phase1-ci.yml`

---

## 8. Migrations Criadas e Estratégia de Rollback

1. **`2026_12_21_220000_create_commercial_pricing_tables.php`**
   - *Up:* cria `customer_groups`, `customer_group_tutor`, `price_tables`, `price_table_items`, `commercial_promotions`, `price_histories` e `discount_authorizations`.
   - *Down:* remove as 7 tabelas na ordem inversa de dependência (`dropIfExists`).
2. **`2026_12_21_220100_seed_pricing_permissions.php`**
   - *Up:* cria as 6 permissões granulares (`pricing.*`) e concede por `slug`/`name`.
   - *Down:* remove as 6 permissões e limpa o cache do `PermissionRegistrar`.

**Reversibilidade validada:** `migrate:fresh` → `migrate:rollback --step=7` → `migrate` aprovado em SQLite local e em **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** no GitHub Actions (Run #40).

---

## 9. Tabelas Novas e Justificativa

| Tabela | Tipo | Justificativa técnica |
|--------|------|-----------------------|
| `customer_groups` + `customer_group_tutor` | Novas | Permitem agrupar tutores comercialmente (VIP, Criadores, Parceiros) com desconto padrão e tabelas exclusivas. |
| `price_tables` + `price_table_items` | Novas | Suportam tabelas nomeadas com vigência, escopo (convênio, grupo, filial, canal, geral), quantidade mínima e espécie/porte. |
| `commercial_promotions` | Nova | Gerencia regras promocionais com vigência, canal, categoria/item, quantidade mínima e trava `stackable`. |
| `price_histories` | Nova | Trilha imutável de auditoria para alterações individuais e reajustes em lote (`batch_uuid`). |
| `discount_authorizations` | Nova | Auditoria dedicada de descontos aplicados e suas alçadas por perfil/operador. |

---

## 10. Rotas e Permissões Criadas

- **6 permissões:** `pricing.view`, `pricing.manage`, `pricing.bulk-adjust`, `pricing.discount.tier1`, `pricing.discount.tier2`, `pricing.discount.unlimited`.
- **15 rotas:** `GET /precos`, `POST/DELETE /precos/tabelas`, `POST/DELETE /precos/tabelas/itens`, `POST/PATCH/DELETE /precos/promocoes`, `POST/DELETE /precos/grupos`, `POST/DELETE /precos/grupos/{group}/tutores`, `POST /precos/reajuste/simular`, `POST /precos/reajuste/aplicar`, `POST /precos/simular-item`.

---

## 11. Integrações Realizadas

- **PDV (`PdvCheckoutService`):** usa `PricingService` para todos os produtos/serviços, grava `pricing_rule_source` em `invoice_items`, valida alçadas percentuais de desconto e registra `DiscountAuthorization`.
- **Loja Pública, Pedidos Online e Portal (`OnlineCatalogService`):** delega diretamente ao `PricingService` mantendo 100% de compatibilidade com os testes das Fases 1–7.
- **Convênios (`ConvenioService`):** integrado à vigência real, limite anual e pré-autorização.
- **Cadastro de Serviços (`ServiceForm`):** integrado a `ServicePriceTier` e `PriceHistory`.

---

## 12. Testes Automatizados Criados e Executados

### Nova suíte criada (`tests/Feature/Pricing/CommercialPricingTest.php` — 6 testes abrangentes, 59 asserções)
1. `pricing precedence expiration blocking and cross channel consistency`
2. `non stackable promotions block incompatible stacking and support quantity and category`
3. `discount tier limits enforce role ceilings and record audit`
4. `bulk price adjustment simulates applies records immutable history and preserves old invoices`
5. `convenio service validates validity annual limit and pre authorization`
6. `service form manages price tiers and pricing ui enforces permissions and branch isolation`

### Execuções realizadas
- Local SQLite (`CommercialPricingTest` + `PdvAndCashSessionTest` + `TutorCrmAndAccountTest`): **22 tests, 267 assertions, 0 failures, 0 errors, 0 deprecations**.
- Regressão cruzada de canais (`OnlineOrdersEndToEndTest` + `PublicSiteAndStoreTest` + `PortalStoreOrdersTest`): **100% green**.
- GitHub Actions Run #40 (SQLite + MySQL 8.0 InnoDB): **todas as suítes das Fases 1–7 + Etapas 1–3 + Node SW + audits + build**.

---

## 13. Resultados Reais dos Testes

- **Local SQLite (`Etapas 1–3`):** `OK (22 tests, 267 assertions)` — 0 falhas, 0 erros, 0 depreciações.
- **GitHub Actions CI — Run #40 (`689f7e8`):** **100% APROVADO (`success`)** nos dois jobs:
  - **Job `Testes (PHP 8.4 + SQLite)`:** `success` — https://github.com/osmair36/vetessence/actions/runs/50932827656/job/157229252132
  - **Job `Testes (PHP 8.4 + MySQL 8.0 InnoDB)` (`DB_STRICT_MODE=true`):** `success` — https://github.com/osmair36/vetessence/actions/runs/50932827656/job/157229252478

---

## 14. Evidências de Funcionamento das Telas e Fluxos

Verificação real executada com **Playwright + Google Chrome headless** sobre cópia isolada de banco SQLite migrado (`scratch/pricing_etapa3_verify.sqlite`, sem alterar `database/database.sqlite`):
- **Console errors:** `0` | **Page errors:** `0` | **HTTP >= 400 errors:** `0`.
- **`/precos` (desktop `1366×768` e mobile `390×844`):**
  1. Criação de tabela de preços `"Tabela VIP Playwright"` confirmada na aba *Tabelas de Preços*.
  2. Simulação de reajuste `+5%` em Serviços gerou prévia detalhada (`7 de 7 item(ns) serão alterados`, ex.: Consulta Emergencial `R$ 250,00 → R$ 262,50`) sem gravar antes da confirmação.
  3. Aplicação do reajuste em lote com justificativa `"Reajuste teste Playwright"` atualizou os 7 serviços e exibiu todos os registros na aba *Histórico & Alçadas* com responsável e valores Antes/Depois.

---

## 15. Resultados de Segurança, Permissões e Isolamento

- **Server-side pricing:** manipulação de preço no payload do PDV continua bloqueada e substituída pelo preço oficial do `PricingService`.
- **Bloqueio de políticas expiradas e anti-empilhamento:** tabelas expiradas são ignoradas; promoções exclusivas (`stackable = false`) bloqueiam empilhamento indevido.
- **Alçadas de desconto:** operador Tier 1 bloqueado acima de 10% (`422`), Tier 2 bloqueado acima de 25% (`422`), descontos aprovados auditados em `discount_authorizations`.
- **Imutabilidade:** `PriceHistory` bloqueia `update`/`delete` (`LogicException`).
- **RBAC e multi-filial:** usuário sem `pricing.view` bloqueado; Tier 1 sem `pricing.bulk-adjust` recebe `403`; operador da Filial B recebe `403` ao tentar remover tabela da Filial A.

---

## 16. Impacto nas Próximas Etapas

- **Etapa 4 (Estoque Operacional, Etiquetas e Scanner):** a impressão de etiquetas de prateleira poderá ler diretamente o preço oficial do `PricingService` para a filial.
- **Etapa 5 (Agenda Consolidada):** serviços agendados já dispõem de gestão completa de `ServicePriceTier` pela UI e cálculo unificado no servidor.

---

## 17. Limitações, Ressalvas ou Pendências

1. **Alçada com aprovação por senha de supervisor no ato do PDV:** atualmente a alçada valida o perfil do operador logado (`tier1` 10%, `tier2` 25%, `unlimited` 100%); um fluxo futuro opcional de "autorização presencial por PIN/credencial de gerente no caixa" pode ser adicionado sobre `DiscountAuthorization` já pronto.
2. **Preços de produtos editados manualmente em `ProductForm`:** o histórico em lote e de serviços já registra `PriceHistory`; alterações individuais de `ProductForm` continuam registradas pelo `AuditObserver` existente e podem futuramente gravar também em `PriceHistory`.

---

## 18. Instruções para Homologação Manual

1. Na branch `feature/evolution-functional-project`, execute `php artisan migrate`.
2. Acesse **Financeiro → Políticas de Preços** (`/precos`).
3. Crie um **Grupo de Clientes** (ex.: *VIP*), vincule um tutor, crie uma **Tabela de Preços** para esse grupo com preço diferenciado de um produto e valide o preço aplicado automaticamente no **PDV (`/pdv`)**.
4. Crie uma **Promoção Exclusiva** e teste que promoções incompatíveis não acumulam.
5. Na aba **Reajuste em Lote**, faça uma **Simulação**, confira a prévia e só então clique em **Aplicar Reajuste em Lote** com justificativa, conferindo a aba **Histórico & Alçadas**.
6. Em **Configurações → Serviços** (`/services`), edite um serviço e cadastre faixas por espécie/porte diretamente no modal.
7. Consulte o novo manual do usuário em `resources/docs/user-manual/29-politicas-de-precos.md`.

---

## 19. Hash dos Commits e Branch Utilizada

- **Branch:** `feature/evolution-functional-project`
- **Etapa 3 (implementação + testes + CI + manuais):** `689f7e8`
- **Branch `main`:** `0674042` (`v1.33.1`) — intacta.

---

## 20. Status de CI e Classificação Final da Etapa

- **GitHub Actions Run #40:** **APROVADO (`success`)** nos dois jobs:
  - Run #40: https://github.com/osmair36/vetessence/actions/runs/50932827656
  - Job SQLite + Node.js + Audits + Build: `success` (https://github.com/osmair36/vetessence/actions/runs/50932827656/job/157229252132)
  - Job MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`) + Migrations Up/Down `--step=7`: `success` (https://github.com/osmair36/vetessence/actions/runs/50932827656/job/157229252478)
- **Classificação Final:** **ETAPA 3 — APROVADA TECNICAMENTE EM DESENVOLVIMENTO, AGUARDANDO APROVAÇÃO HUMANA EXPLÍCITA PARA INICIAR A ETAPA 4.**
