# Agenda Consolidada da Equipe, Recursos e Lista de Espera

Módulo operacional unificado de agendamento com visão simultânea por profissional e recurso compartilhado, trava real de concorrência entre todos os canais (Recepção, API, Portal do Tutor e Loja Online), controle de salas/equipamentos, encaixes autorizados, lista de espera priorizada e indicadores operacionais em tempo real.

## Acesso

Menu lateral **Atendimento**:
- **Agenda Consolidada** (`/agenda-consolidada`) — permissão `schedule.consolidated.view`
- **Agendamentos** (`/appointments`, modos Calendário e Tabela `?view=table`) — permissão `atendimentos`
- **Painel de Fluxo** (`/appointments/flow-board`) — permissão `atendimentos`
- **Salas e Recursos** (`/recursos`) — permissões `resources.view` / `resources.manage`
- **Lista de Espera** (`/lista-espera`) — permissões `waitlist.view` / `waitlist.manage`

---

## 1. Agenda Consolidada (`/agenda-consolidada`)

Exibe lado a lado:
- **Colunas simultâneas da Equipe:** veterinários, especialistas (com especialidades cadastradas) e equipe de banho & tosa, exibindo taxa de ocupação, turnos (`StaffSchedule`), folgas aprovadas (`StaffTimeOff`) e agendamentos do dia.
- **Colunas simultâneas de Recursos Compartilhados:** consultórios, centro cirúrgico, salas de procedimentos, equipamentos e mesas de banho & tosa, exibindo bloqueios de manutenção e reservas.
- **Painel Operacional:** taxa de ocupação (%), ociosidade acumulada, ativos/total, encaixes, em andamento, check-in/espera, atrasos em tempo real, faltas, cancelamentos, concluídos, fila de espera e capacidade por unidade.
- **Filtros:** data, unidade, grupo de equipe, especialidade, sala/recurso e busca livre por pet/tutor.

---

## 2. Salas, Consultórios e Equipamentos (`/recursos`)

Permite cadastrar recursos compartilhados por unidade com tipo e capacidade (`capacity`), ativar/inativar e registrar **bloqueios de manutenção/esterilização** (`resource_blocks`).

- Bloqueios de manutenção impedem agendamentos (inclusive encaixes) na janela bloqueada.
- Recursos com `capacity = 1` possuem trava atômica `resource_slot_lock_key` no banco de dados.

---

## 3. Lista de Espera e Encaixes (`/lista-espera`)

- **Priorização:** `Urgente`, `Alta`, `Normal` e `Baixa`, com data e período desejados.
- **Sugestão de vagas livres:** destaca automaticamente horários disponíveis no dia.
- **Notificação segura (LGPD):** registra a disponibilidade e cria log em `notification_logs` respeitando o consentimento (`whatsapp_opt_in` / `notify_email`) do tutor.
- **Conversão em 1 clique:** cria o agendamento oficial sob trava de concorrência (`AppointmentBookingService`) e remove automaticamente o item da fila ativa (`status = scheduled`).
- **Encaixe autorizado (`schedule.fit-in`):** permite sobrepor o profissional com justificativa obrigatória (`fit_in_reason`), sem violar bloqueios de sala/recurso.

---

## 4. Concorrência Real e Correções Aplicadas

- **Motor único (`AppointmentBookingService`):** todos os canais internos (Recepção, API, OnlineBooking, Lista de Espera) compartilham a mesma chave única `slot_lock_key` e lock transacional do Portal do Tutor, bloqueando sobreposições exatas e parciais.
- **Liberação automática de vaga:** cancelar ou marcar `no_show` limpa `slot_lock_key` e `resource_slot_lock_key`, liberando o horário imediatamente.
- **Timestamps operacionais:** transições de status no Painel de Fluxo ou API registram `checked_in_at`, `started_at` e `completed_at`.
- **Correções de estabilidade:** corrigido `StaffScheduleObserver` (não cancela mais consultas válidas ao editar escala), corrigido deslocamento UTC (+3h) no arrastar-e-soltar do calendário, ativado o botão **Modo Tabela** (`/appointments?view=table`), preenchimento automático `?date=&time=` ao clicar no calendário e corrigida a agregação por unidade no `CorporateDashboardController`.
