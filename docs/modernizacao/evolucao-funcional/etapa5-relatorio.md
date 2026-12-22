# Relatório Técnico — Etapa 5: Agenda Consolidada da Equipe e Recursos

**Projeto:** Evolução Funcional do Amigo Bicho (`osmair36/vetessence`)  
**Etapa:** 5 de 6 — Agenda Consolidada da Equipe e Recursos  
**Data:** 21/12/2026  
**Branch de desenvolvimento:** `feature/evolution-functional-project`  
**Branch principal (`main`):** `06740425da3379c299508b1d8ffecc3b61638dfb` (`v1.33.1`) — preservada intacta, sem merge, sem deploy e sem release.

---

## 1. Objetivo da Etapa

Unificar o agendamento operacional do Amigo Bicho sob um motor único com concorrência real (`AppointmentBookingService`) compatível com todos os canais (Recepção Web, API, Portal do Tutor, Loja Online e Lista de Espera), entregando:
- Visão consolidada simultânea de profissionais (veterinários, especialistas, equipe de banho & tosa) e recursos compartilhados (salas, consultórios, centro cirúrgico, equipamentos, mesas de banho & tosa) com filtros completos;
- Cadastro e gestão de recursos compartilhados por unidade com bloqueios de manutenção/esterilização e validação conjunta profissional + recurso;
- Lista de espera priorizada (`Urgente`, `Alta`, `Normal`, `Baixa`) com sugestão de vagas livres, notificação respeitando consentimento LGPD e conversão atômica em agendamento (com remoção automática da fila);
- Encaixes autorizados por permissão (`schedule.fit-in`) com justificativa obrigatória sem burlar bloqueios de sala/recurso;
- Painel operacional com indicadores reais (taxa de ocupação, ociosidade, atrasos, em andamento, check-in/espera, faltas, cancelamentos, concluídos, fila de espera e capacidade por unidade) e timestamps reais (`checked_in_at`, `started_at`, `completed_at`);
- Correção integral das falhas herdadas identificadas na auditoria da Etapa 0 (`StaffScheduleObserver`, `flow-board`, drag-and-drop UTC +3h, Modo Tabela, `CorporateDashboardController`, `OnlineReservationService`, `Api\AppointmentController::calendar()` e `appointments.status` ENUM em MySQL 8.0).

---

## 2. Diagnóstico Inicial

Na auditoria da Etapa 0 (`docs/modernizacao/evolucao-funcional/01-matriz-funcionalidades.md`), foram identificadas as seguintes lacunas e falhas críticas na Frente 5:
1. **Concorrência desprotegida fora do Portal:** `AppointmentController`, `Api\AppointmentController`, `OnlineBookingController::confirm` e `OnlineReservationService::confirmForPaidOrder` não usavam lock nem gravavam `slot_lock_key`; cancelamentos internos não limpavam `slot_lock_key = null` (travando a vaga permanentemente para o Portal).
2. **`StaffScheduleObserver` cancelando consultas válidas:** chamava `isSlotAvailable()` sem passar `$excludeAppointmentId` (além de usar `BranchScope` e data com `00:00:00` no SQLite), cancelando consultas válidas ao editar a escala do veterinário.
3. **Sem recursos compartilhados nem lista de espera:** apenas coluna texto livre `appointments.room` sem validação, sem cadastro de salas/equipamentos, sem bloqueios de manutenção e sem fila de espera/encaixes.
4. **Bugs na agenda e no painel de fluxo:** botão "Modo Tabela" recarregava o calendário; drag-and-drop usava `toISOString()` deslocando +3h (UTC); clique no calendário enviava `?date&time` ignorados em `appointments/create`; `flow-board.blade.php` lia `$appointment->start_time` (inexistente) e submetia `PUT appointments.update` inválido; `CorporateDashboardController` usava `$branchId` em vez de `$branch->id` e mutava o query builder no loop.
5. **Bug MySQL 8.0 strict mode descoberto no CI Run #44:** coluna legada `appointments.status` era `ENUM('scheduled','confirmed','in_progress','completed','cancelled','no_show')` sem `'checked_in'` e `'waiting'`, causando truncamento (`SQLSTATE[01000]: 1265`) em MySQL 8.0.

---

## 3. Funcionalidades Já Existentes Reaproveitadas

- `Appointment` (incluindo `slot_lock_key`, `groomer_id`, `pet_shop_subscription_id`, `booked_via_portal`), `AppointmentService`, `StaffSchedule`, `StaffTimeOff`, `OnlineSlotReservation`.
- `VetAvailabilityService` e `PortalAppointmentService` (preservados 100% compatíveis, compartilhando exatamente o mesmo `slot_lock_key` e lock de cache `"slot-booking:vet:{$vetId}:{$date}"`).
- `PricingService` (Etapa 3) para precificação oficial de serviços vinculados a agendamentos.
- `NotificationLog` para auditoria de notificações da Lista de Espera respeitando opt-in LGPD.
- FullCalendar 6, Spatie RBAC, `BranchContext`, AdminLTE 3D e botão `Voltar` global.

---

## 4. Novas Funcionalidades Implementadas

1. **Motor Único de Reserva e Concorrência (`App\Services\Scheduling\AppointmentBookingService`):**
   - Travas ordenadas de cache + trava de escrita no banco (SQLite `PRAGMA busy_timeout` / MySQL `FOR UPDATE`) para profissional (`vet_id` / `groomer_id`) + recurso compartilhado (`resource_id`).
   - Validação de sobreposição exata e parcial (`slotStart < aptEnd && slotEnd > aptStart`), `OnlineSlotReservation`, `ClinicResource.capacity` e `ResourceBlock`.
   - Chaves únicas `slot_lock_key` (unificada com o Portal) e `resource_slot_lock_key` (para recursos com capacidade 1), liberadas automaticamente (`null`) em `cancelled` e `no_show`.
   - Encaixes autorizados (`is_fit_in` + `fit_in_reason` obrigatório + gate `schedule.fit-in`) que não violam bloqueios de manutenção de salas/equipamentos.
   - Gravação automática de `checked_in_at`, `started_at` e `completed_at` em `updateStatus()`.
2. **Agenda Consolidada e Painel Operacional (`/agenda-consolidada` — `ConsolidatedScheduleController` + `ConsolidatedScheduleService` + `resources/views/scheduling/consolidated.blade.php`):**
   - Faixas simultâneas por profissional (veterinários, especialistas, equipe de banho & tosa) com taxa de ocupação, turno, folga e botão de agendamento rápido.
   - Faixas simultâneas de recursos compartilhados (salas, consultórios, centro cirúrgico, equipamentos, mesas de banho & tosa) com bloqueios de manutenção e reservas.
   - 6 cartões de KPIs operacionais (Taxa de Ocupação %, Ociosidade, Ativos/Total/Encaixes, Em Andamento/Check-in, Atrasos Agora/Faltas/Cancelamentos, Concluídos/Fila de Espera) + tabela de capacidade por unidade.
   - Filtros por data, unidade, grupo de equipe, especialidade (`users.specialties`), sala/recurso e busca livre.
3. **Salas, Consultórios e Equipamentos Compartilhados (`/recursos` — `ClinicResourceController` + `resources/views/scheduling/resources.blade.php`):**
   - Cadastro por unidade (`consultorio`, `surgery_center`, `room`, `equipment`, `grooming_table`, `kennel`, `other`), capacidade, ativação/inativação e gestão de bloqueios de manutenção (`ResourceBlock`).
4. **Lista de Espera e Encaixes (`/lista-espera` — `WaitlistController` + `WaitlistService` + `resources/views/scheduling/waitlist.blade.php`):**
   - Fila ordenada por prioridade (`Urgente` → `Alta` → `Normal` → `Baixa`), data desejada e ordem de chegada.
   - Sugestão automática de horários livres do dia (`findAlternativeSlots()`).
   - Registro de notificação de vaga respeitando consentimento LGPD (`whatsapp_opt_in` / `notify_email`) sem disparo externo não autorizado.
   - Conversão atômica em 1 clique para `Appointment` via `AppointmentBookingService`, removendo automaticamente o item da fila ativa (`status = scheduled`).

---

## 5. Correções Aplicadas

- **`App\Observers\StaffScheduleObserver`:** corrigido para passar `$appointment->branch_id`, `0` e `$appointment->id` como `$excludeAppointmentId`, usar `Appointment::withoutBranch()` + `substr($date, 0, 10)` (compatível com SQLite/MySQL) e limpar `slot_lock_key` e `resource_slot_lock_key` quando um agendamento precisa ser cancelado por redução de escala.
- **`App\Http\Controllers\AppointmentController` + `resources/views/appointments/index.blade.php`:**
  - Ativado o **Modo Tabela** real (`?view=table`) e filtros por unidade, profissional, sala/recurso, tipo e status;
  - Corrigido o bug de **drag-and-drop UTC (+3h)** substituindo `toISOString()` por formatação local de data/hora;
  - Clique no calendário pré-preenche `date`, `time`, `vet_id` e `resource_id` em `appointments/create`;
  - Todas as mutações (`store`, `update`, `reschedule`, `updateStatus`) passaram a usar `AppointmentBookingService`.
- **`resources/views/appointments/flow-board.blade.php`:** corrigida leitura de horário (`$appointment->time` no lugar de `$appointment->start_time`), ação de mudança de status corrigida para `PATCH route('appointments.update-status', $appointment)`, rótulos em português, badge de atraso e fix CSS `.card-title`.
- **`App\Http\Controllers\Api\AppointmentController`:** `store`/`update` integrados ao `AppointmentBookingService`; `calendar()` corrigido para `whereDate` (corrigindo intervalo de 1 dia em SQLite) + novos filtros + `grooming` + `resource_name`.
- **`App\Http\Controllers\OnlineBookingController::confirm()`:** migrado para `AppointmentBookingService::book()`.
- **`App\Services\OnlineOrders\OnlineReservationService::confirmForPaidOrder()`:** corrigido `'consultation'` → `'consulta'` e adicionado preenchimento de `slot_lock_key`.
- **`App\Http\Controllers\CorporateDashboardController`:** corrigido vazamento de filtros entre unidades (`$branch->id` + consultas isoladas por filial sem mutar o query builder).
- **`App\Models\Appointment`:** adicionado rótulo em português para `'grooming'`, `'vacina'`, `'exame'` e `'emergencia'` em `getTypeLabelAttribute()`.
- **Migration MySQL/MariaDB (`appointments.status`):** promovida de `ENUM` legado para `VARCHAR(30) NOT NULL DEFAULT 'scheduled'`, corrigindo truncamento em strict mode para `'checked_in'` e `'waiting'`.

---

## 6. Arquivos Criados

- `database/migrations/2026_12_21_240000_create_clinic_resources_waitlist_and_schedule_enhancements.php`
- `database/migrations/2026_12_21_240100_seed_scheduling_and_resources_permissions.php`
- `app/Models/ClinicResource.php`
- `app/Models/ResourceBlock.php`
- `app/Models/AppointmentWaitlist.php`
- `app/Services/Scheduling/AppointmentBookingService.php`
- `app/Services/Scheduling/ConsolidatedScheduleService.php`
- `app/Services/Scheduling/WaitlistService.php`
- `app/Http/Controllers/ConsolidatedScheduleController.php`
- `app/Http/Controllers/ClinicResourceController.php`
- `app/Http/Controllers/WaitlistController.php`
- `resources/views/scheduling/consolidated.blade.php`
- `resources/views/scheduling/resources.blade.php`
- `resources/views/scheduling/waitlist.blade.php`
- `resources/docs/user-manual/31-agenda-consolidada-recursos.md`
- `tests/Feature/Scheduling/ConsolidatedScheduleAndResourcesTest.php`
- `docs/modernizacao/evolucao-funcional/etapa5-relatorio.md`

---

## 7. Arquivos Modificados

- `app/Models/Appointment.php`
- `app/Models/User.php`
- `app/Providers/AppServiceProvider.php`
- `app/Observers/StaffScheduleObserver.php`
- `app/Http/Controllers/AppointmentController.php`
- `app/Http/Controllers/Api/AppointmentController.php`
- `app/Http/Controllers/OnlineBookingController.php`
- `app/Http/Controllers/CorporateDashboardController.php`
- `app/Services/OnlineOrders/OnlineReservationService.php`
- `routes/web.php`
- `resources/views/layouts/adminlte.blade.php`
- `resources/views/appointments/index.blade.php`
- `resources/views/appointments/create.blade.php`
- `resources/views/appointments/flow-board.blade.php`
- `resources/docs/user-manual/index.md`
- `resources/docs/technical-manual/index.md`
- `.github/workflows/phase1-ci.yml`

---

## 8. Alterações de Banco de Dados e Migrations

1. **`2026_12_21_240000_create_clinic_resources_waitlist_and_schedule_enhancements.php`:**
   - Cria `clinic_resources`, `resource_blocks` e `appointment_waitlists`.
   - Adiciona em `appointments`: `resource_id` (FK `clinic_resources`), `resource_slot_lock_key` (unique), `checked_in_at`, `started_at`, `completed_at`, `is_fit_in`, `fit_in_reason`.
   - Adiciona em `users`: `specialties` (`json` nullable).
   - Em MySQL/MariaDB, amplia `appointments.status` para `VARCHAR(30) NOT NULL DEFAULT 'scheduled'`.
   - Rollback limpo com remoção de FKs e unique antes das colunas.
2. **`2026_12_21_240100_seed_scheduling_and_resources_permissions.php`:**
   - Cadastra e atribui as 6 permissões: `schedule.consolidated.view`, `schedule.fit-in`, `resources.view`, `resources.manage`, `waitlist.view`, `waitlist.manage`.

**Validação de migração:** `up → rollback --step=2 → up` validada em SQLite isolado local, e `migrate:fresh → migrate:rollback --step=11 → migrate` validada em **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** no CI Run #45.

---

## 9. Regras de Negócio Aplicadas

- Conflitos exatos e parciais de veterinário, tosador/banhista e recurso compartilhado são bloqueados no servidor e no banco.
- Portal do Tutor e Recepção/API/Waitlist compartilham a mesma chave única `slot_lock_key`.
- Cancelamento e `no_show` liberam imediatamente `slot_lock_key` e `resource_slot_lock_key`.
- Bloqueios de manutenção em recursos (`resource_blocks`) bloqueiam inclusive encaixes.
- Encaixe exige permissão `schedule.fit-in` e motivo obrigatório (`fit_in_reason`).
- Conversão da Lista de Espera cria o agendamento sob lock e remove automaticamente o registro da fila ativa (`status = scheduled`).
- Edição de escala (`StaffSchedule`) preserva agendamentos ainda dentro do turno e só cancela (com liberação de lock) os que ficarem fora da nova janela.

---

## 10. Segurança e Permissões

- **Novas permissões RBAC:** `schedule.consolidated.view`, `schedule.fit-in`, `resources.view`, `resources.manage`, `waitlist.view`, `waitlist.manage`.
- **Segregação de encaixe:** usuário sem `schedule.fit-in` recebe `403` ao tentar registrar encaixe sobreposto.
- **Isolamento por filial:** usuários escopados a uma unidade recebem `403` ao tentar acessar/modificar recursos, bloqueios ou itens de lista de espera de outra unidade.
- **LGPD:** notificação de lista de espera respeita `whatsapp_opt_in` / `notify_email`, registra auditoria em `notification_logs` e não dispara mensagens externas reais em testes/dev.

---

## 11. Testes Automatizados Criados e Executados

- **Novo arquivo de teste:** `tests/Feature/Scheduling/ConsolidatedScheduleAndResourcesTest.php` (**5 testes abrangentes**, 60 asserções).
- **Execução local consolidada (SQLite `:memory:`, PHP 8.4.27):**
  - `ConsolidatedScheduleAndResourcesTest` (5) + `OperationalInventoryScannerLabelsTest` (8) + `PdvAndCashSessionTest` (11) + `TutorCrmAndAccountTest` (5) + `CommercialPricingTest` (6) + `NavigationBackAnd3dVisibilityTest` (3) + `PortalAppointmentsTest` (6) = **44 testes, 496 asserções, 0 erros, 0 falhas, 0 depreciações**.
- **CI GitHub Actions — Run #45 (`b7a1eb4`):**
  - URL: https://github.com/osmair36/vetessence/actions/runs/50948203885
  - Job **Testes (PHP 8.4 + SQLite)**: `success` (`157280832679`) — Fases 1, 3, 4, 5 (+ Node SW), 7, Evolução Etapas 1–5, `composer audit` (0 advisories), `npm audit`, build portal.
  - Job **Testes (PHP 8.4 + MySQL 8.0 InnoDB)**: `success` (`157280833178`) — migrations fresh/rollback (`--step=11`)/up em strict SQL mode InnoDB + Fases 1, 3, 4, 5, 7 + Evolução Etapas 1–5.

---

## 12. Validação Manual / Visual / Interface

Verificação end-to-end executada em **Google Chrome headless via Playwright** sobre base SQLite isolada (`scratch/scheduling_etapa5_verify.sqlite`):
- Fluxos exercitados de ponta a ponta: login admin → `/recursos` (cadastro de `Consultório 01`) → `/lista-espera` (inclusão urgente → visualização de vagas livres → conversão em agendamento real via modal) → `/agenda-consolidada` (KPIs operacionais + faixas simultâneas de equipe e recursos) → `/appointments?view=table` (Modo Tabela com filtros) → `/appointments/flow-board` (Painel de Fluxo com horário real, badge de atraso e transições) → mobile `390×844` em `/agenda-consolidada`.
- **Resultados:** `consoleErrors = 0`, `pageErrors = 0`, `httpErrors = 0`.
- **Ajustes capturados na inspeção das screenshots:** correção do float `.card-title` nos cartões do `flow-board.blade.php` e tradução do rótulo `'grooming'` → `'Banho e Tosa'` em `Appointment::getTypeLabelAttribute()`.

---

## 13. Compatibilidade com SQLite e MySQL

- 100% validada em **SQLite** (local + CI) e **MySQL 8.0 InnoDB (`DB_STRICT_MODE=true`)** (CI Run #45), incluindo correção real do `ENUM` legado de `appointments.status` capturada pelo job MySQL no Run #44 e comprovada verde no Run #45.

---

## 14. Regressão dos Módulos Existentes

- Zero regressões detectadas nas Fases 1, 3, 4, 5, 7 (incluindo testes de concorrência multiprocesso do Portal do Tutor) e nas Etapas 1–4 em SQLite e MySQL 8.0 InnoDB.

---

## 15. Documentação Atualizada

- Novo manual do usuário: `resources/docs/user-manual/31-agenda-consolidada-recursos.md`.
- Índices atualizados: `resources/docs/user-manual/index.md` e `resources/docs/technical-manual/index.md`.
- Relatório técnico: `docs/modernizacao/evolucao-funcional/etapa5-relatorio.md`.

---

## 16. Limitações Conhecidas

- A notificação da lista de espera registra o evento em `notification_logs` respeitando o opt-in LGPD, mas o disparo ativo via WhatsApp Cloud API depende de credenciais de homologação/produção (mantido desabilitado em desenvolvimento/testes conforme regra de governança).
- O campo `users.specialties` (JSON) está pronto no banco, model e filtro da Agenda Consolidada; a gestão visual de tags de especialidades no formulário de edição de usuários poderá ser enriquecida futuramente conforme necessidade da clínica.

---

## 17. Riscos Residuais

- **Baixo:** agendamentos legados criados antes da Etapa 5 com `slot_lock_key = null` continuam protegidos pela verificação de sobreposição temporal em `AppointmentBookingService::assertProfessionalAvailable()` e `PortalAppointmentService::hasOverlap()`.
- **Baixo:** o cálculo de taxa de ocupação assume expediente padrão de 8h (480 min) quando o profissional não possui turno explícito em `staff_schedules` nem folga aprovada no dia.

---

## 18. Commits, Branch e CI

- **Branch de trabalho:** `feature/evolution-functional-project`
- **Branch `main`:** `06740425da3379c299508b1d8ffecc3b61638dfb` (inalterada, sem merge)
- **Commits Etapa 5:**
  - `26309c25e7d83949a5256d05ede000f2b041e552` (`feat(scheduling): implement Etapa 5 consolidated team/resource agenda, waitlist, locks and operational panel`)
  - `b7a1eb461ba5c21d826800592055a85acf1000c7` (`fix(scheduling): widen appointments.status to VARCHAR(30) on MySQL/MariaDB for checked_in and waiting`)
- **CI GitHub Actions Run #45 (100% verde — SQLite + MySQL 8.0 InnoDB):** https://github.com/osmair36/vetessence/actions/runs/50948203885

---

## 19. Critérios de Aceite da Etapa 5

| Critério | Status |
|---|---|
| Visão consolidada simultânea de equipe e recursos compartilhados com filtros | Atendido e validado |
| Recursos compartilhados por unidade com bloqueios de manutenção | Atendido e validado |
| Travas reais de concorrência profissional + recurso unificadas com o Portal | Atendido e validado |
| Liberação automática de `slot_lock_key` e `resource_slot_lock_key` ao cancelar/no_show | Atendido e validado |
| Encaixes autorizados por permissão com justificativa obrigatória | Atendido e validado |
| Lista de espera priorizada, LGPD-safe e conversão com remoção automática | Atendido e validado |
| Painel operacional com KPIs reais e timestamps (`checked_in_at`/`started_at`/`completed_at`) | Atendido e validado |
| Correções de `StaffScheduleObserver`, `flow-board`, drag-and-drop UTC, Modo Tabela e `CorporateDashboard` | Atendido e validado |
| Testes PHPUnit + CI SQLite e MySQL 8.0 InnoDB 100% verdes + validação Playwright | Atendido e validado |
| `main` intacta, sem merge, sem deploy e sem release | Atendido e confirmado |

---

## 20. Próximo Passo Proposto

Aguardar **aprovação humana explícita** para encerrar a Etapa 5 e autorizar o início da **Etapa 6 — Biblioteca Clínica e Farmacológica Integrada** (última frente funcional antes da Regressão Integrada Final).
