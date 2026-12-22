# Relatório Técnico — Etapa 6: Biblioteca Clínica e Farmacológica Integrada

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 6 de 6 — Biblioteca Clínica e Farmacológica Integrada  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `06740425da3379c299508b1d8ffecc3b61638dfb` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Consolidar a camada de apoio clínico, farmacológico e de governança editorial do Amigo Bicho aproveitando integralmente prontuários, prescrições, bulário veterinário, interações medicamentosas e registros de peso já existentes, entregando:
- Biblioteca clínica unificada (`clinical_library_entries`) com busca rápida integrada ao Prontuário (`MedicalRecordForm`);
- Modelos de atendimento SOAP configuráveis (`attendance_templates`) por especialidade e tipo de atendimento, aplicáveis diretamente no Prontuário;
- Governança editorial transversal (`draft` → `in_review` → `approved` → `outdated` → `archived`) com versionamento imutável (`clinical_content_revisions`) e aprovação técnica restrita a profissional com permissão `clinical-library.approve` **e** número de **CRMV válido**;
- Farmacologia veterinária integrada em tempo real (`PharmacologyService` + `DrugInteractionService` corrigido): cálculo posológico por espécie/peso sem nunca inventar ou extrapolar doses humanas, detecção de interações medicamentosas case-insensitive, alertas de sobredose, contraindicações, avisos de espécie e status editorial não aprovado diretamente na tela de Prescrição;
- Acompanhamento evolutivo de peso (`WeightTrackingService` + `WeightRecordController`): cálculo automático de variação (kg/%), alertas informativos configuráveis (sem emitir diagnóstico automático), contexto de medição, sincronização automática a partir de `vital_signs.weight` do Prontuário e gráfico Chart.js funcional;
- Correção crítica de `MedicalRecordForm` (preservação de receitas estruturadas/assinadas ao editar prontuário e correção do carregamento de `vet_id`/`user_id`), correção Livewire v3 do `DosageCalculator`, endurecimento dos Gates em `AppServiceProvider` e patch de segurança `league/commonmark` (`2.11.1`, `GHSA-3jp3-hwvj-8g9p`).

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/01-matriz-funcionalidades.md`), foram identificadas as seguintes falhas e lacunas na Frente 6:
1. **Bug crítico em `MedicalRecordForm::save()` e `loadRecord()`:** ao editar um prontuário, `loadRecord()` lia `$record->vet_id` (em vez de `$record->user_id`) quebrando a validação, e `save()` executava `$record->prescriptions()->delete()`, podendo destruir receitas estruturadas (`prescription_items`) e assinadas digitalmente.
2. **Farmacologia desconectada da prescrição:** `DrugInteractionService` nunca era chamado na prescrição e `between()` falhava em SQLite por ser case-sensitive; `DosageCalculator` tinha bug Livewire v3 (`wire:model` sem `.live`) e `drug_formulary` não possuía faixa min/max, unidade, frequência, duração, contraindicações, avisos de espécie, fonte bibliográfica nem governança editorial.
3. **Gráfico de peso inoperante:** `WeightRecordController::index()` não passava `$pet`, logo o gráfico em `weight-records/index.blade.php` nunca renderizava; faltavam cálculo de variação (kg/%), alertas informativos, contexto de medição e sincronização com `vital_signs.weight`.
4. **Inexistência** de biblioteca clínica unificada, modelos SOAP integrados ao prontuário, fluxo editorial com aprovação restrita por CRMV e histórico imutável de revisões.

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- `MedicalRecord` + `MedicalRecordForm` (Livewire 3), `Prescription` + `PrescriptionItem` + `PrescriptionController` + `prescriptions/_form.blade.php`.
- `DrugFormulary`, `DrugInteraction`, `DrugInteractionService`, `DosageCalculator` (Livewire 3).
- `WeightRecord`, `WeightRecordController`, `WeightRecordForm`, `Chart.js`.
- `User` (`crmv`, `formatted_crmv`, `is_veterinarian`), Spatie RBAC, `AppServiceProvider` Gates, AdminLTE 3D e botão `Voltar` global.
- Privacidade clínica do Portal do Tutor (`shared_with_tutor = false` por padrão) preservada intacta.

---

## 4. Novas Funcionalidades Implementadas

1. **Biblioteca Clínica, Modelos SOAP e Hub Farmacológico (`/biblioteca-clinica` — `ClinicalLibraryController` + `resources/views/clinical-library/index.blade.php`):**
   - 4 abas integradas: **Biblioteca Clínica**, **Modelos SOAP**, **Bulário & Farmacologia** (com `DosageCalculator` ao vivo) e **Governança & Revisões** (histórico imutável).
   - Busca rápida JSON (`GET /biblioteca-clinica/pesquisa`) retornando exclusivamente conteúdos aprovados (`editorial_status = approved`).
2. **Governança Editorial e Revisões Imutáveis (`App\Services\Clinical\ClinicalGovernanceService` + `ClinicalContentRevision`):**
   - Ciclo `draft` → `in_review` → `approved` → `outdated` → `archived` unificado para `ClinicalLibraryEntry`, `AttendanceTemplate` e `DrugFormulary`.
   - Aprovação exige **permissão `clinical-library.approve` E `users.crmv` válido** (caso contrário retorna `403` ou `422`).
   - Edição de conteúdo incrementa `version`, retorna o status para `draft` até nova aprovação técnica e registra snapshot completo em `clinical_content_revisions` (bloqueando `update`/`delete` via `\LogicException`).
3. **Avaliação Farmacológica em Tempo Real (`App\Services\Clinical\PharmacologyService` + `POST /farmacologia/verificar-prescricao`):**
   - Botão **Verificar Interações e Posologia** integrado diretamente em `resources/views/prescriptions/_form.blade.php`.
   - Verifica interações medicamentosas entre todos os itens prescritos, calcula faixa posológica estritamente veterinária (nunca extrapola dose humana ou entre espécies), alerta sobredose (`overdose_max_absolute` / `overdose_weight_range`), teto aplicado (`max_dose_exceeded`), incompatibilidade de espécie (`species_mismatch`), contraindicações e referência editorial não aprovada (`editorial_not_approved`).
4. **Apoio Clínico SOAP e Biblioteca no Prontuário (`MedicalRecordForm`):**
   - Seletor de modelos SOAP aprovados (**Aplicar SOAP** preenche apenas campos vazios) e pesquisa em tempo real na Biblioteca Clínica aprovada diretamente na tela do prontuário.
5. **Acompanhamento Ponderal Inteligente (`App\Services\Clinical\WeightTrackingService`):**
   - Calcula automaticamente `variation_kg`, `variation_percent` e `alert_level` (`normal`, `attention` ≥ 5%, `alert` ≥ 10%), sincroniza `vital_signs.weight` do Prontuário com `weight_records`, entrega dataset cronológico em `GET /weight-records/{pet}/chart-data` e exibe gráfico Chart.js + banner informativo (sem diagnóstico automático) em `/weight-records?pet_id=...`.

---

## 5. Correções Aplicadas

- **`App\Livewire\MedicalRecordForm`:** corrigido `loadRecord()` para carregar `$record->user_id ?: $record->vet_id`; corrigido `save()` e `loadRecord()` para preservar integralmente receitas estruturadas (`prescription_items`) e assinadas digitalmente (`digital_signature`) ao editar um prontuário.
- **`App\Services\DrugInteractionService`:** corrigido `between()` e `forDrug()` com `LOWER(...)` para busca case-insensitive compatível com SQLite e MySQL 8.0, e ordenação por gravidade em `check()`.
- **`resources/views/livewire/dosage-calculator.blade.php` + `App\Models\DrugFormulary`:** corrigida reatividade Livewire v3 (`wire:model.live`), exibição de faixa min/max, alerta de teto de dose máxima, contraindicações, fonte bibliográfica e status editorial.
- **`App\Http\Controllers\WeightRecordController` + `resources/views/weight-records/index.blade.php`:** corrigida passagem de `$pet`, `$pets` e `$weightSummary` habilitando o gráfico Chart.js e filtro por paciente.
- **`App\Providers\AppServiceProvider`:** migrados os 79 Gates legados de `hasPermissionTo()` para `checkPermissionTo()`, evitando exceções 500 `PermissionDoesNotExist` ao renderizar a sidebar para usuários não-super-admin.
- **Segurança de dependências (`composer.lock`):** atualizado `league/commonmark` (`2.10.15` → `2.11.1`) eliminando o advisory recém-publicado `GHSA-3jp3-hwvj-8g9p` (`composer audit`: 0 advisories).

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_250000_create_clinical_library_governance_and_weight_enhancements.php`
- `database/migrations/2026_12_21_250100_seed_clinical_library_and_governance_permissions.php`
- `app/Models/ClinicalLibraryEntry.php`
- `app/Models/AttendanceTemplate.php`
- `app/Models/ClinicalContentRevision.php`
- `app/Services/Clinical/ClinicalGovernanceService.php`
- `app/Services/Clinical/PharmacologyService.php`
- `app/Services/Clinical/WeightTrackingService.php`
- `app/Http/Controllers/ClinicalLibraryController.php`
- `resources/views/clinical-library/index.blade.php`
- `resources/docs/user-manual/32-biblioteca-clinica-farmacologia.md`
- `tests/Feature/Clinical/ClinicalLibraryPharmacologyAndWeightTest.php`
- `docs/modernizacao/evolucao-funcional/etapa6-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Models/DrugFormulary.php`
- `app/Models/WeightRecord.php`
- `app/Services/DrugInteractionService.php`
- `app/Http/Controllers/WeightRecordController.php`
- `app/Livewire/MedicalRecordForm.php`
- `app/Providers/AppServiceProvider.php`
- `routes/web.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/views/livewire/dosage-calculator.blade.php`
- `resources/views/livewire/medical-record-form.blade.php`
- `resources/views/prescriptions/_form.blade.php`
- `resources/views/weight-records/index.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `.github/workflows/phase1-ci.yml`
- `composer.lock`

---

## 8. Alterações de Banco de Dados e Migrations

1. **`2026_12_21_250000_create_clinical_library_governance_and_weight_enhancements.php`:**
   - Cria `clinical_library_entries`, `attendance_templates` e `clinical_content_revisions`.
   - Expande `drug_formulary` (+15 colunas farmacológicas e de governança editorial).
   - Expande `weight_records` (`context`, `medical_record_id`, `appointment_id`, `variation_kg`, `variation_percent`, `alert_level`).
   - Rollback limpo com `dropForeign` antes de `dropColumn` e drop reverso de tabelas.
2. **`2026_12_21_250100_seed_clinical_library_and_governance_permissions.php`:**
   - Cadastra e atribui as 6 permissões: `clinical-library.view`, `clinical-library.manage`, `clinical-library.review`, `clinical-library.approve`, `attendance-templates.manage`, `pharmacology.evaluate`.

**Validação de migração:** `up → rollback --step=2 → up` validada em SQLite isolado local, e `migrate:fresh → migrate:rollback --step=13 → migrate` validada em **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** no CI Run #48.

---

## 9. Regras de Negócio Aplicadas

- Aprovação clínica exige permissão `clinical-library.approve` **e** número de **CRMV** preenchido no perfil do profissional.
- Apenas entradas e modelos SOAP com `editorial_status = approved` são exibidos no apoio clínico integrado ao Prontuário.
- Editar conteúdo clínico incrementa versão e retorna para `draft` até nova aprovação técnica.
- Revisões em `clinical_content_revisions` são imutáveis (update/delete bloqueados).
- Cálculo farmacológico nunca inventa dose humana nem extrapola entre espécies distintas.
- Alertas de peso são informativos e nunca emitem diagnóstico clínico automático.
- Edição de prontuário nunca apaga prescrições estruturadas (`prescription_items`) nem assinadas digitalmente.

---

## 10. Segurança e Permissões

- **Novas permissões RBAC:** `clinical-library.view`, `clinical-library.manage`, `clinical-library.review`, `clinical-library.approve`, `attendance-templates.manage`, `pharmacology.evaluate`.
- **Segregação clínica/RT:** perfil técnico sem `clinical-library.approve` recebe `403`; mesmo um `super-admin` sem CRMV cadastrado recebe `422` ao tentar aprovar conteúdo clínico.
- **Privacidade clínica do Portal:** preservada integralmente (`PortalMedicalRecordsTest` e `PortalPrescriptionsTest` 100% verdes em SQLite e MySQL 8.0).
- **Auditoria de dependências:** `composer audit` 100% verde (0 vulnerabilidades após patch de `league/commonmark` para `2.11.1`).

---

## 11. Testes Automatizados Criados e Executados

- **Novo arquivo de teste:** `tests/Feature/Clinical/ClinicalLibraryPharmacologyAndWeightTest.php` (**4 testes abrangentes**).
- **Execução local consolidada (SQLite `:memory:`, PHP 8.4.27):**
  - `ClinicalLibraryPharmacologyAndWeightTest` (4) + `ConsolidatedScheduleAndResourcesTest` (5) + `OperationalInventoryScannerLabelsTest` (8) + `PdvAndCashSessionTest` (11) + `TutorCrmAndAccountTest` (5) + `CommercialPricingTest` (6) + `NavigationBackAnd3dVisibilityTest` (3) + `PortalMedicalRecordsTest` (3) + `PortalPrescriptionsTest` (1) = **46 testes, 520 asserções, 0 erros, 0 falhas, 0 depreciações**.
- **CI GitHub Actions — Run #48 (`9d68f4f`):**
  - URL: https://github.com/osmair36/vetessence/actions/runs/50954337462
  - Job **Testes (PHP 8.4 + SQLite)**: `success` (`157301240498`) — Fases 1, 3, 4, 5 (+ Node SW), 7, Evolução Etapas 1–6, `composer audit` (0 advisories), `npm audit`, build portal.
  - Job **Testes (PHP 8.4 + MySQL 8.0 InnoDB)**: `success` (`157301240789`) — migrations fresh/rollback (`--step=13`)/up em strict SQL mode InnoDB + Fases 1, 3, 4, 5, 7 + Evolução Etapas 1–6.

---

## 12. Validação Manual / Visual / Interface

Verificação end-to-end executada em **Google Chrome headless via Playwright** sobre base SQLite isolada (`scratch/clinical_etapa6_verify.sqlite`):
- Fluxos exercitados de ponta a ponta: login admin → `/biblioteca-clinica?tab=library` (criação de `Dermatite Atópica Canina` v1 em rascunho) → `/biblioteca-clinica?tab=templates` (criação de `Consulta Clínica Geral SOAP` v1) → `/biblioteca-clinica?tab=pharmacology` (`Calculadora Posológica Veterinária` + Bulário) → `/biblioteca-clinica?tab=governance` (histórico imutável de revisões exibindo as 2 revisões criadas) → `/weight-records` (9.017 registros históricos carregados com filtro por pet, variação e contexto) → mobile `390×844` em `/biblioteca-clinica?tab=pharmacology`.
- **Resultados:** `consoleErrors = 0`, `pageErrors = 0`, `httpErrors = 0`.

---

## 13. Compatibilidade com SQLite e MySQL

- 100% validada em **SQLite** (local + CI) e **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** (CI Run #48), incluindo `migrate:fresh → migrate:rollback --step=13 → migrate` e consultas `LOWER(...)` case-insensitive em ambos os motores.

---

## 14. Regressão dos Módulos Existentes

- Zero regressões nas Fases 1, 3, 4, 5, 7 e nas Etapas 1, 2, 3, 4 e 5 em SQLite e MySQL 8.0 InnoDB (Run #48 100% verde).

---

## 15. Documentação Atualizada

- Novo manual do usuário: `resources/docs/user-manual/32-biblioteca-clinica-farmacologia.md`.
- Índices atualizados: `resources/docs/user-manual/index.md` e `resources/docs/technical-manual/index.md`.
- Relatório técnico: `docs/modernizacao/evolucao-funcional/etapa6-relatorio.md`.

---

## 16. Limitações Conhecidas

- O bulário (`drug_formulary`) e a biblioteca clínica (`clinical_library_entries`) iniciam sem conteúdo clínico pré-populado automaticamente por IA, exigindo curadoria, fonte bibliográfica e aprovação pelo Médico-Veterinário Responsável Técnico (CRMV) da clínica — garantindo segurança clínica e responsabilidade técnica.
- A avaliação farmacológica em prescrição requer que os medicamentos estejam cadastrados no bulário veterinário para a espécie do pet; itens não cadastrados exibem aviso explícito de ausência de referência.

---

## 17. Riscos Residuais

- **Baixo:** registros legados de `weight_records` importados antes da Etapa 6 (ex.: importação SISVETW) apresentam `variation_kg = null` na listagem histórica até que novas medições sejam gravadas ou o gráfico do paciente seja aberto (o `WeightTrackingService::getPetWeightSummary()` calcula a variação em tempo real para o resumo e gráfico mesmo em dados legados).

---

## 18. Commits, Branch e CI

- **Branch de trabalho:** `feature/evolution-functional-project`
- **Branch `main`:** `06740425da3379c299508b1d8ffecc3b61638dfb` (inalterada, sem merge)
- **Commits Etapa 6:**
  - `9c399197aed23788cd1179fc3f392f37c82ad357` (`feat(clinical): implement Etapa 6 clinical library, SOAP templates, pharmacology checks, weight tracking and CRMV governance`)
  - `9d68f4fe2690fd167915e6696aec50f04501d109` (`chore(deps): patch league/commonmark to 2.11.1 to resolve GHSA-3jp3-hwvj-8g9p`)
- **CI GitHub Actions Run #48 (100% verde — SQLite + MySQL 8.0 InnoDB):** https://github.com/osmair36/vetessence/actions/runs/50954337462

---

## 19. Critérios de Aceite da Etapa 6

| Critério | Status |
|---|---|
| Biblioteca clínica unificada com pesquisa integrada ao Prontuário | Atendido e validado |
| Modelos de atendimento SOAP configuráveis e aplicáveis no Prontuário | Atendido e validado |
| Preservação de receitas estruturadas/assinadas ao editar prontuário (`MedicalRecordForm`) | Atendido e validado |
| Farmacologia veterinária integrada à prescrição (interações case-insensitive, sobredose, sem inventar dose humana) | Atendido e validado |
| Acompanhamento de peso (variação kg/%, alertas sem diagnóstico automático, contexto, sync prontuário, gráfico Chart.js) | Atendido e validado |
| Governança editorial completa (`draft`→`in_review`→`approved`→`outdated`/`archived`) com CRMV obrigatório e revisões imutáveis | Atendido e validado |
| Testes PHPUnit + CI SQLite e MySQL 8.0 InnoDB 100% verdes + `composer audit` (0 advisories) + Playwright | Atendido e validado |
| `main` intacta, sem merge, sem deploy e sem release | Atendido e confirmado |

---

## 20. Próximo Passo Proposto

Todas as **6 etapas funcionais (Etapas 1 a 6)** do **Projeto de Evolução Funcional do Amigo Bicho** estão implementadas, testadas e verdes em SQLite + MySQL 8.0 InnoDB na branch `feature/evolution-functional-project`.

Aguardo sua **aprovação explícita da Etapa 6** e autorização para executar a **Regressão Integrada Final** (e, somente caso você deseje e autorize expressamente, orientações sobre merge para `main`, versionamento `version:bump` e geração do instalador Windows).
