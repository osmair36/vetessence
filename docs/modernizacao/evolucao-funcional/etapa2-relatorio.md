# Relatório Técnico — Etapa 2: CRM e Conta-Corrente do Tutor

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 2 de 6 — CRM e Conta-Corrente do Tutor  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `0674042` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Entregar o módulo completo de **CRM Comercial e Conta-Corrente do Tutor**, integrando:
- **Extrato financeiro consolidado** na ficha do tutor e em tela dedicada (`/tutors/{tutor}/extrato`) com filtros completos;
- **Conta-corrente baseada em ledger imutável** (`tutor_account_entries`), com saldo sempre derivado dos lançamentos, atomicidade sob concorrência, integração direta ao PDV (uso de crédito e débito autorizado) e estornos em crédito;
- **Painel CRM & Carteira de Tutores** (`/crm`) com indicadores comerciais, segmentação salva e registro de interações comerciais, mantendo separação estrita de dados clínicos e sem disparo automático de campanhas;
- **Correção da violação LGPD de opt-out em `TutorForm`** e correção de `$topClients` em `ReportController`.

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/01-matriz-funcionalidades.md`), foram identificadas as lacunas da Frente 2:
1. Ficha do tutor (`tutors/show.blade.php`) listava apenas as 5 últimas faturas sem paginação, sem filtros, sem conta-corrente e sem link para histórico de notificações (`tutors.communication`).
2. Inexistência de livro-razão (ledger) para crédito antecipado, uso de crédito no PDV, débito autorizado, quitação parcial/total, estorno convertido em crédito ou ajustes compensatórios.
3. Ausência de painel de CRM comercial, indicadores individuais/de carteira e segmentos comerciais salvos.
4. **Bug crítico LGPD em `app/Livewire/TutorForm.php` (L177-179):** toda edição de tutor sobrescrevia `notify_sms = true` e `notify_email = true`, destruindo recusas (opt-out) previamente registradas.
5. **Bug em `app/Http/Controllers/ReportController.php` (L67-75):** `$topClients` usava `INNER JOIN users`, descartando todos os tutores sem `user_id` (maioria da base).

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- `Tutor`, `Pet`, `Invoice`, `InvoiceItem`, `InvoicePayment`, `InvoiceRefund`, `CashSession`, `CashMovement` (Etapa 1).
- `ConsentLog` / `ConsentLoggable` e colunas LGPD já existentes em `tutors` (`whatsapp_opt_in*`, `notify_*`, `portal_notify_marketing`).
- `NotificationLog` e rota `tutors.communication`.
- `PdvCheckoutService`, `PdvController`, `InvoiceRefundService` e `InvoiceController` (estendidos sem duplicar vendas/estornos).
- `BranchContext`, Spatie RBAC, AdminLTE 3D e botão `Voltar` global.

---

## 4. Novas Funcionalidades Implementadas

1. **Conta-Corrente Imutável do Tutor (`TutorAccountService` + `TutorAccountEntry`):**
   - Saldo **100% derivado** da soma de `signed_amount` em centavos inteiros; model bloqueia `updating` e `deleting` com `LogicException` garantindo imutabilidade.
   - Proteção contra corrida e gasto duplo de crédito via `Cache::lock("tutor_account:{$tutor->id}")` + `DB::transaction()` + `Tutor::lockForUpdate()` + `idempotency_key` única.
   - Operações: `depositCredit` (crédito antecipado com registro no caixa aberto), `consumeCredit` (validação estrita de crédito disponível), `authorizeDebit` (permissão `tutor-account.debit` + justificativa obrigatória), `settleDebit` (quitação parcial ou total com integração ao caixa aberto), `recordRefundCredit` (estorno convertido em crédito) e `recordAdjustment` (permissão `tutor-account.adjust` + justificativa obrigatória).
2. **Integração Direta ao PDV e Estornos:**
   - `PdvController::search()` retorna `account_balance` e `available_credit` do tutor (zero dado clínico).
   - `PdvCheckoutService` aceita `credito_tutor` (único ou combinado em pagamento dividido) e `conta_corrente` (débito autorizado sob permissão `tutor-account.debit`), sem distorcer o saldo físico da gaveta de dinheiro.
   - `InvoiceRefundService::refund()` suporta `refund_method = 'credito_tutor'`, creditando diretamente o ledger da conta-corrente do tutor.
3. **Extrato Financeiro Consolidado (`TutorStatementService`):**
   - Linha do tempo unificada de faturas, pagamentos, lançamentos de conta-corrente (com saldo após cada movimentação) e estornos.
   - Filtros por período (`date_from` / `date_to`), animal (`pet_id`), categoria (`category_id`), unidade (`branch_id`), situação (`status`) e tipo de evento (`type`).
   - Disponível tanto em aba dedicada da ficha (`tutors.show`) quanto em página completa (`/tutors/{tutor}/extrato`).
4. **Painel CRM, Indicadores Comerciais, Segmentação e Contatos (`CrmAnalyticsService`, `CrmController`, `TutorContact`, `CrmSegment`):**
   - KPIs da carteira (`/crm`): total de tutores, recorrentes, inativos (dias configuráveis), tutores com pendência, total de créditos e débitos em conta e total com opt-in WhatsApp.
   - KPIs individuais na ficha do tutor: total gasto histórico, gasto no período, ticket médio, última compra, última visita comercial (via `pets.id`, zero dado clínico), frequência média entre compras, top produtos e top serviços.
   - Segmentos comerciais salvos com whitelist estrita de filtros (impedindo qualquer filtro clínico) e respeito às flags de opt-in LGPD — **sem disparo automático de campanhas**.
   - Registro de interações comerciais (`TutorContact`: canal, direção, categoria, assunto, resumo, resultado e data de follow-up) na aba *CRM & Contatos* da ficha do tutor.

---

## 5. Correções Aplicadas

- **`app/Livewire/TutorForm.php` + `resources/views/livewire/tutor-form.blade.php`:** corrigida a sobrescrita forçada de `notify_sms`/`notify_email`; checkboxes explícitos de E-mail, SMS e Marketing (LGPD) carregam e preservam opt-outs em toda edição e registram alterações via `ConsentLog`.
- **`app/Http/Controllers/ReportController.php`:** `$topClients` alterado de `INNER JOIN users` para `LEFT JOIN users` com `COALESCE(users.name, tutors.name)` compatível com SQLite e MySQL 8.0 (`ONLY_FULL_GROUP_BY`).
- **Compatibilidade MySQL 8.0 (`f60cede`):** Run #37 detectou `Unknown column 'tutor_id'` em `appointments` no MySQL 8.0; `CrmAnalyticsService` corrigido para consultar última visita via `whereIn('pet_id', $tutor->pets()->pluck('pets.id'))`, validado 100% verde na Run #38.

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_210000_create_tutor_account_and_crm_tables.php`
- `database/migrations/2026_12_21_210100_seed_crm_and_tutor_account_permissions.php`
- `app/Models/TutorAccountEntry.php`
- `app/Models/TutorContact.php`
- `app/Models/CrmSegment.php`
- `app/Services/Crm/TutorAccountService.php`
- `app/Services/Crm/TutorStatementService.php`
- `app/Services/Crm/CrmAnalyticsService.php`
- `app/Http/Controllers/CrmController.php`
- `app/Http/Controllers/TutorAccountController.php`
- `resources/views/crm/index.blade.php`
- `resources/views/tutors/statement.blade.php`
- `resources/views/tutors/partials/account-modals.blade.php`
- `resources/docs/user-manual/28-crm-e-conta-corrente.md`
- `tests/Feature/Crm/TutorCrmAndAccountTest.php`
- `docs/modernizacao/evolucao-funcional/etapa2-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Models/Tutor.php`
- `app/Models/InvoicePayment.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/Pdv/PdvCheckoutService.php`
- `app/Services/Pdv/InvoiceRefundService.php`
- `app/Http/Controllers/PdvController.php`
- `app/Http/Controllers/InvoiceController.php`
- `app/Http/Controllers/TutorController.php`
- `app/Http/Controllers/ReportController.php`
- `app/Livewire/TutorForm.php`
- `routes/web.php`
- `resources/views/livewire/tutor-form.blade.php`
- `resources/views/tutors/show.blade.php`
- `resources/views/pdv/index.blade.php`
- `resources/views/invoices/show.blade.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `.github/workflows/phase1-ci.yml`

---

## 8. Migrations Criadas e Estratégia de Rollback

1. **`2026_12_21_210000_create_tutor_account_and_crm_tables.php`**
   - *Up:* cria `tutor_account_entries`, `tutor_contacts` e `crm_segments` com FKs e índices por tutor/filial/data.
   - *Down:* remove as 3 tabelas em ordem segura (`dropIfExists`).
2. **`2026_12_21_210100_seed_crm_and_tutor_account_permissions.php`**
   - *Up:* cria as 7 permissões granulares (`crm.*` e `tutor-account.*`) e concede por `slug` ou `name` (português/inglês).
   - *Down:* remove as 7 permissões e limpa cache do `PermissionRegistrar`.

**Reversibilidade validada:** `migrate:fresh` → `migrate:rollback --step=5` → `migrate` aprovado em SQLite local e em **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** no GitHub Actions (Run #38).

---

## 9. Tabelas Novas e Justificativa

| Tabela | Tipo | Justificativa técnica |
|--------|------|-----------------------|
| `tutor_account_entries` | Nova | Não existia ledger de conta-corrente do tutor; garante imutabilidade, saldo 100% derivado, `idempotency_key` e rastreio de autorizador/justificativa. |
| `tutor_contacts` | Nova | Separa interações comerciais CRM (ligação, balcão, orçamento, follow-up) dos prontuários clínicos e dos logs técnicos de disparo (`notification_logs`). |
| `crm_segments` | Nova | Persiste definições reutilizáveis de segmentação comercial por filial, com whitelist impedindo critérios clínicos. |

---

## 10. Rotas e Permissões Criadas

| Rota | Método | Permissão | Finalidade |
|------|--------|-----------|------------|
| `/crm` (`crm.index`) | `GET` | `crm.view` | Painel CRM e carteira de tutores |
| `/crm/segmentos` (`crm.segments.store`) | `POST` | `crm.segments.manage` | Salvar segmento comercial |
| `/crm/segmentos/{segment}` (`crm.segments.destroy`) | `DELETE` | `crm.segments.manage` | Excluir segmento comercial |
| `/tutors/{tutor}/extrato` (`tutors.statement`) | `GET` | `tutor-account.view` / `tutores` | Extrato financeiro consolidado |
| `/tutors/{tutor}/conta-corrente/credito` (`tutors.account.credit`) | `POST` | `tutor-account.credit` | Lançar crédito antecipado |
| `/tutors/{tutor}/conta-corrente/debito` (`tutors.account.debit`) | `POST` | `tutor-account.debit` | Autorizar débito em conta-corrente |
| `/tutors/{tutor}/conta-corrente/quitar` (`tutors.account.settle`) | `POST` | `tutor-account.credit` | Quitar débito (parcial ou total) |
| `/tutors/{tutor}/conta-corrente/ajuste` (`tutors.account.adjust`) | `POST` | `tutor-account.adjust` | Lançar ajuste compensatório auditado |
| `/tutors/{tutor}/contatos` (`tutors.contacts.store`) | `POST` | `crm.contacts.create` | Registrar interação comercial |

---

## 11. Integrações Realizadas

- **PDV (Etapa 1):** uso de `credito_tutor` e `conta_corrente` no checkout (inclusive dividido), exibindo saldo do tutor na busca sem dados clínicos.
- **Caixa (Etapa 1):** créditos antecipados e quitações pagos em espécie registram automaticamente movimentação no turno aberto do operador.
- **Estornos (Etapa 1):** estorno de fatura paga pode ser convertido diretamente em crédito na conta-corrente do tutor.
- **LGPD (`ConsentLog`):** edição de preferências de comunicação no `TutorForm` preserva opt-outs e audita alterações de consentimento.
- **Relatórios:** `ReportController::financial` passa a incluir todos os tutores em `$topClients` via `LEFT JOIN users`.

---

## 12. Testes Automatizados Criados e Executados

### Nova suíte criada (`tests/Feature/Crm/TutorCrmAndAccountTest.php` — 5 testes abrangentes, 78 asserções)
1. `tutor account ledger is immutable idempotent and derives balance`
2. `pdv uses tutor credit blocks overdraft and supports authorized debit and refund credit`
3. `consolidated statement filters by pet category date branch and status`
4. `crm indicators segmentation never expose clinical data`
5. `tutor form preserves lgpd opt out and logs contacts and enforces permissions`

### Execuções realizadas
- Local SQLite `:memory:` (`PdvAndCashSessionTest` + `TutorCrmAndAccountTest` + `NavigationBackAnd3dVisibilityTest`): **19 tests, 230 assertions, 0 failures, 0 errors, 0 deprecations**.
- GitHub Actions Run #38 (SQLite + MySQL 8.0 InnoDB): **todas as suítes das Fases 1, 3, 4, 5, 7 + Etapa 1 + Etapa 2 + Node SW + audits + build**.

---

## 13. Resultados Reais dos Testes

- **Local SQLite (`Etapa 1 + Etapa 2 + Navegação`):** `OK (19 tests, 230 assertions)` — 0 falhas, 0 erros, 0 depreciações.
- **GitHub Actions CI — Run #38 (`f60cede`):** **100% APROVADO (`success`)** nos dois jobs:
  - **Job `Testes (PHP 8.4 + SQLite)`:** `success` — https://github.com/osmair36/vetessence/actions/runs/50928761376/job/157215491456
  - **Job `Testes (PHP 8.4 + MySQL 8.0 InnoDB)` (`DB_STRICT_MODE=true`):** `success` — https://github.com/osmair36/vetessence/actions/runs/50928761376/job/157215491788

---

## 14. Evidências de Funcionamento das Telas e Fluxos

Verificação real executada com **Playwright + Google Chrome headless** sobre cópia isolada de banco SQLite migrado (`scratch/crm_etapa2_verify.sqlite`, contendo 2.824 tutores reais, sem alterar `database/database.sqlite`):
- **Console errors:** `0` | **Page errors:** `0` | **HTTP >= 400 errors:** `0`.
- **`/crm` (desktop `1366×768` e mobile `390×844`):** carregou todos os 2.824 tutores com KPIs, filtros comerciais, badges LGPD e menu lateral 3D (`Cadastros → CRM / Carteira`).
- **`/tutors/915`:** exibiu cartão de consentimentos LGPD, cartão *Posição Financeira & CRM* e abas *Pets & Convênios*, *Extrato & Conta-Corrente* e *CRM & Contatos*.
- **Fluxo interativo completo:** lançamento de crédito antecipado de `R$ 120,00` via modal `#modalDepositCredit` → verificação em `/tutors/915/extrato` (`Saldo em Conta-Corrente: R$ 120,00`, lançamento `CC-#1`) → registro de interação comercial na aba *CRM & Contatos* (`Follow-up comercial pós-banho`) salvo e exibido no histórico → atualização imediata do KPI `Créditos em Conta: R$ 120,00` no painel `/crm`.

---

## 15. Resultados de Segurança, Permissões e Isolamento

- **Imutabilidade do ledger:** tentativas de `update()` ou `delete()` em `TutorAccountEntry` lançam `LogicException`.
- **Anti-overdraft concorrente:** lock distribuído + `lockForUpdate()` em `Tutor` + bloqueio de crédito insuficiente (`422`).
- **Privacidade clínica:** `MedicalRecord` com diagnóstico confidencial (`DIAGNOSTICO_CONFIDENCIAL_XYZ`) nunca aparece em `/crm`, `/tutors/{id}`, `/tutors/{id}/extrato` ou `/pdv/search`; filtros clínicos enviados na criação de segmentos são descartados por whitelist.
- **LGPD:** `TutorForm` preserva 100% dos opt-outs em edições e registra histórico em `ConsentLog`.
- **RBAC e multi-filial:** usuário sem `crm.view` bloqueado; recepção sem `tutor-account.debit`/`adjust` recebe `403`; operador da Filial B bloqueado (`403`) ao tentar excluir segmento da Filial A.

---

## 16. Impacto nas Próximas Etapas

- **Etapa 3 (Políticas Comerciais e Preços):** a carteira CRM e a classificação comercial (`ativo_recorrente`, `inativo`, etc.) fornecem base natural para futuros grupos de clientes (`customer_groups`) e tabelas diferenciadas sem acoplamento clínico.
- **Etapa 5 (Agenda Consolidada):** contatos de follow-up e histórico financeiro enriquecem a visão da recepção sem misturar prontuário clínico.

---

## 17. Limitações, Ressalvas ou Pendências

1. **Disparo de campanhas:** intencionalmente não implementado disparo automático em massa a partir de segmentos (mantendo conformidade LGPD e exigência de aprovação operacional).
2. **Carteira muito grande (> 20.000 tutores):** a agregação atual de `/crm` executa 3 queries SQL agregadas + paginação em memória sobre a coleção da filial; para 2.824 tutores responde em milissegundos, mas em redes corporativas muito extensas poderá migrar futuramente para view materializada ou paginação SQL direta.

---

## 18. Instruções para Homologação Manual

1. Na branch `feature/evolution-functional-project`, execute `php artisan migrate`.
2. Acesse **Cadastros → CRM / Carteira** (`/crm`), teste filtros (situação, inatividade, pendências, crédito, opt-in WhatsApp/E-mail/Marketing) e salve um segmento comercial.
3. Abra a ficha de um tutor (`/tutors/{id}`), clique em **Editar Cadastro / Preferências**, desmarque E-mail/SMS/Marketing, salve, edite novamente o nome e confirme que todas as recusas (opt-out) foram preservadas.
4. Na ficha do tutor (ou em **Extrato Completo**), lance um **Crédito Antecipado**, use esse crédito no **PDV (`/pdv`)** (inclusive combinado com PIX), teste um **Estorno em Crédito** na fatura e registre uma **Interação Comercial** na aba *CRM & Contatos*.
5. Consulte o novo manual do usuário em `resources/docs/user-manual/28-crm-e-conta-corrente.md`.

---

## 19. Hash dos Commits e Branch Utilizada

- **Branch:** `feature/evolution-functional-project`
- **Etapa 0:** `6595d82`
- **Etapa 1:** `88cd3d8`, `7c52f1f`, `83f68df`
- **Etapa 2 (implementação + testes + CI + manuais):** `6be6228`
- **Etapa 2 (correção MySQL 8.0 `appointments.pet_id`):** `f60cede`
- **Branch `main`:** `0674042` (`v1.33.1`) — intacta.

---

## 20. Status de CI e Classificação Final da Etapa

- **GitHub Actions Run #38:** **APROVADO (`success`)** nos dois jobs:
  - Run #38: https://github.com/osmair36/vetessence/actions/runs/50928761376
  - Job SQLite + Node.js + Audits + Build: `success` (https://github.com/osmair36/vetessence/actions/runs/50928761376/job/157215491456)
  - Job MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`) + Migrations Up/Down `--step=5`: `success` (https://github.com/osmair36/vetessence/actions/runs/50928761376/job/157215491788)
- **Classificação Final:** **ETAPA 2 — APROVADA TECNICAMENTE EM DESENVOLVIMENTO, AGUARDANDO APROVAÇÃO HUMANA EXPLÍCITA PARA INICIAR A ETAPA 3.**
