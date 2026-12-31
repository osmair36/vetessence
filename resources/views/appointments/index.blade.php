@extends('layouts.adminlte', ['title' => 'Agenda'])

@push('styles')
<style>
    #calendar { max-width: 100%; margin: 0 auto; }
    .fc-event { cursor: pointer; }
</style>
@endpush

@section('content')
@include('scheduling._unified_tabs', ['activeTab' => 'appointments', 'selectedDate' => request('date', today()->toDateString())])

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: .5rem;">
    <div class="small text-muted">
        <i class="fas fa-info-circle mr-1"></i> Visualize consultas, retornos, cirurgias, vacinas, exames e banho &amp; tosa em calendário ou lista.
    </div>
    <div class="btn-group btn-group-sm">
        <a href="{{ route('appointments.index', array_merge(request()->except('view', 'page'), ['view' => 'calendar'])) }}"
           class="btn {{ ($viewMode ?? 'calendar') === 'calendar' ? 'btn-dark' : 'btn-outline-secondary' }}">
            <i class="fas fa-calendar-alt mr-1"></i> Calendário
        </a>
        <a href="{{ route('appointments.index', array_merge(request()->except('view', 'page'), ['view' => 'table'])) }}"
           class="btn {{ ($viewMode ?? 'calendar') === 'table' ? 'btn-dark' : 'btn-outline-secondary' }}">
            <i class="fas fa-table mr-1"></i> Modo Tabela
        </a>
    </div>
</div>

<div class="card card-outline card-primary mb-3">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('appointments.index') }}" id="appointments-filter-form" class="form-row align-items-end">
            <input type="hidden" name="view" value="{{ $viewMode ?? 'calendar' }}">
            <div class="form-group col-md-2 mb-2">
                <label class="small font-weight-bold mb-1">Unidade</label>
                <select id="branch-filter" name="branch_id" class="form-control form-control-sm">
                    <option value="">Todas</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2 mb-2">
                <label class="small font-weight-bold mb-1">Profissional</label>
                <select id="vet-filter" name="vet_id" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    @foreach($veterinarians as $vet)
                        <option value="{{ $vet->id }}" {{ request('vet_id') == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2 mb-2">
                <label class="small font-weight-bold mb-1">Sala / Recurso</label>
                <select id="resource-filter" name="resource_id" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    @foreach(($resources ?? []) as $res)
                        <option value="{{ $res->id }}" {{ request('resource_id') == $res->id ? 'selected' : '' }}>{{ $res->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2 mb-2">
                <label class="small font-weight-bold mb-1">Tipo</label>
                <select id="type-filter" name="type" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    <option value="consulta" {{ request('type') == 'consulta' ? 'selected' : '' }}>Consulta</option>
                    <option value="retorno" {{ request('type') == 'retorno' ? 'selected' : '' }}>Retorno</option>
                    <option value="emergencia" {{ request('type') == 'emergencia' ? 'selected' : '' }}>Emergência</option>
                    <option value="cirurgia" {{ request('type') == 'cirurgia' ? 'selected' : '' }}>Cirurgia</option>
                    <option value="vacina" {{ request('type') == 'vacina' ? 'selected' : '' }}>Vacina</option>
                    <option value="exame" {{ request('type') == 'exame' ? 'selected' : '' }}>Exame</option>
                    <option value="grooming" {{ request('type') == 'grooming' ? 'selected' : '' }}>Banho & Tosa</option>
                </select>
            </div>
            <div class="form-group col-md-2 mb-2">
                <label class="small font-weight-bold mb-1">Status</label>
                <select id="status-filter" name="status" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    <option value="scheduled" {{ request('status') == 'scheduled' ? 'selected' : '' }}>Agendado</option>
                    <option value="confirmed" {{ request('status') == 'confirmed' ? 'selected' : '' }}>Confirmado</option>
                    <option value="checked_in" {{ request('status') == 'checked_in' ? 'selected' : '' }}>Check-in</option>
                    <option value="waiting" {{ request('status') == 'waiting' ? 'selected' : '' }}>Aguardando</option>
                    <option value="in_progress" {{ request('status') == 'in_progress' ? 'selected' : '' }}>Em Andamento</option>
                    <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Concluído</option>
                    <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Cancelado</option>
                    <option value="no_show" {{ request('status') == 'no_show' ? 'selected' : '' }}>Faltou</option>
                </select>
            </div>
            <div class="form-group col-md-2 mb-2">
                <button type="submit" class="btn btn-primary btn-sm btn-block">
                    <i class="fas fa-filter mr-1"></i> Filtrar
                </button>
            </div>
        </form>
    </div>
</div>

@if(($viewMode ?? 'calendar') === 'table')
    <div class="card">
        <div class="card-body table-responsive p-0">
            <table class="table table-hover table-striped table-sm mb-0">
                <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Pet / Tutor</th>
                        <th>Profissional</th>
                        <th>Sala / Recurso</th>
                        <th>Tipo</th>
                        <th>Status</th>
                        <th>Notificação</th>
                        <th class="text-right">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($appointments as $apt)
                        @php
                            $aptTime = $apt->time instanceof \Carbon\CarbonInterface
                                ? $apt->time->format('H:i')
                                : substr((string) ($apt->time ?? ''), 0, 5);
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $apt->date?->format('d/m/Y') }}</strong>
                                <span class="text-muted">{{ $aptTime }}</span>
                                @if($apt->is_fit_in)
                                    <span class="badge badge-warning ml-1">Encaixe</span>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $apt->pet->name ?? '-' }}</strong>
                                <small class="text-muted d-block">{{ $apt->pet?->tutors?->first()?->name ?? '-' }}</small>
                            </td>
                            <td>{{ $apt->vet->name ?? $apt->groomer->name ?? '-' }}</td>
                            <td>{{ $apt->resource->name ?? $apt->room ?? '—' }}</td>
                            <td>{{ $apt->type_label }}</td>
                            <td><span class="badge badge-secondary">{{ $apt->status_label }}</span></td>
                            <td>
                                @include('vaccination-center._contact_status_badge', [
                                    'reminders' => $apt->reminders,
                                ])
                            </td>
                            <td class="text-right text-nowrap">
                                <button type="button"
                                        onclick="openManualNotifyModal('appointment', {{ $apt->id }}, {{ json_encode(($apt->pet->name ?? 'Pet') . ' — ' . $apt->type_label . ' (' . ($apt->date?->format('d/m/Y') ?? '') . ' ' . $aptTime . ')') }}, '')"
                                        class="btn btn-xs bg-teal text-white"
                                        title="Marcar como Notificado Manualmente">
                                    <i class="fas fa-user-check"></i>
                                </button>
                                <a href="{{ route('appointments.show', $apt) }}" class="btn btn-xs btn-outline-info" title="Visualizar"><i class="fas fa-eye"></i></a>
                                <a href="{{ route('appointments.edit', $apt) }}" class="btn btn-xs btn-outline-primary" title="Editar"><i class="fas fa-edit"></i></a>
                                <form action="{{ route('appointments.destroy', $apt) }}" method="POST" class="d-inline" onsubmit="return confirm('Excluir este agendamento?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-xs btn-outline-danger" title="Excluir"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Nenhum agendamento encontrado para os filtros aplicados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($appointments->hasPages())
            <div class="card-footer">{{ $appointments->links() }}</div>
        @endif
    </div>
    @include('vaccination-center._modals')
@else
    <div class="card">
        <div class="card-body">
            <div id="calendar"></div>
        </div>
    </div>

    <!-- Appointment Detail Modal -->
    <div class="modal fade" id="appointmentModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detalhes do Agendamento</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <table class="table table-sm mb-0">
                        <tr><th>Pet</th><td id="appointment-pet"></td></tr>
                        <tr><th>Tutor</th><td id="appointment-tutor"></td></tr>
                        <tr><th>Profissional</th><td id="appointment-vet"></td></tr>
                        <tr><th>Sala / Recurso</th><td id="appointment-resource"></td></tr>
                        <tr><th>Tipo</th><td id="appointment-type"></td></tr>
                        <tr><th>Horário</th><td id="appointment-time"></td></tr>
                        <tr><th>Status</th><td id="appointment-status"></td></tr>
                        <tr><th>Motivo</th><td id="appointment-reason"></td></tr>
                    </table>
                </div>
                <div class="modal-footer">
                    <a id="appointment-view-btn" href="#" class="btn btn-info btn-sm">
                        <i class="fas fa-eye"></i> Visualizar
                    </a>
                    <a id="appointment-edit-btn" href="#" class="btn btn-primary btn-sm">
                        <i class="fas fa-edit"></i> Editar
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@if(($viewMode ?? 'calendar') === 'calendar')
@push('modals')
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.20/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/daygrid@6.1.20/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/timegrid@6.1.20/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/interaction@6.1.20/index.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var calendarEl = document.getElementById('calendar');
    if (!calendarEl) return;

    function pad2(n) { return String(n).padStart(2, '0'); }
    function formatLocalDate(d) {
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }
    function formatLocalTime(d) {
        return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
    }

    var calendar = new FullCalendar.Calendar(calendarEl, {
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },
        locale: 'pt-br',
        buttonText: { today: 'Hoje', month: 'Mês', week: 'Semana', day: 'Dia' },
        firstDay: 1,
        height: 'auto',
        editable: true,
        selectable: true,
        selectMirror: true,
        dayMaxEvents: 4,
        noEventsText: 'Nenhum agendamento',
        events: function (fetchInfo, successCallback, failureCallback) {
            var params = {
                start: fetchInfo.startStr.slice(0, 10),
                end: fetchInfo.endStr.slice(0, 10)
            };
            ['branch-filter:branch_id', 'vet-filter:vet_id', 'resource-filter:resource_id', 'type-filter:type', 'status-filter:status'].forEach(function (pair) {
                var parts = pair.split(':');
                var v = document.getElementById(parts[0])?.value;
                if (v) params[parts[1]] = v;
            });
            fetch('/appointments/calendar-json?' + new URLSearchParams(params))
                .then(function (res) {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(function (data) { successCallback(data); })
                .catch(function (err) { failureCallback(err); });
        },
        eventClick: function (info) {
            var props = info.event.extendedProps;
            var statusLabels = {
                'scheduled': 'Agendado', 'confirmed': 'Confirmado', 'checked_in': 'Check-in',
                'waiting': 'Aguardando', 'in_progress': 'Em Andamento', 'completed': 'Concluído',
                'cancelled': 'Cancelado', 'no_show': 'Faltou'
            };
            var statusColors = {
                'scheduled': 'primary', 'confirmed': 'success', 'checked_in': 'info',
                'waiting': 'info', 'in_progress': 'warning', 'completed': 'secondary',
                'cancelled': 'danger', 'no_show': 'dark'
            };

            document.getElementById('appointment-pet').textContent = props.pet_name || '-';
            document.getElementById('appointment-tutor').textContent = props.tutor_name || '-';
            document.getElementById('appointment-vet').textContent = props.vet_name || '-';
            document.getElementById('appointment-resource').textContent = props.resource_name || '—';
            document.getElementById('appointment-type').textContent = props.type || '-';
            document.getElementById('appointment-time').textContent = props.time || '-';
            document.getElementById('appointment-reason').textContent = props.reason || '-';
            document.getElementById('appointment-status').innerHTML =
                '<span class="badge badge-' + (statusColors[props.status] || 'secondary') + '">' +
                (statusLabels[props.status] || props.status) + '</span>';

            document.getElementById('appointment-view-btn').href = '/appointments/' + info.event.id;
            document.getElementById('appointment-edit-btn').href = '/appointments/' + info.event.id + '/edit';

            $('#appointmentModal').modal('show');
        },
        eventDrop: function (info) { updateAppointmentDate(info); },
        eventResize: function (info) { updateAppointmentDate(info); },
        select: function (info) {
            var d = info.startStr.slice(0, 10);
            var t = info.startStr.length >= 16 ? info.startStr.slice(11, 16) : '09:00';
            window.location.href = '/appointments/create?date=' + encodeURIComponent(d) + '&time=' + encodeURIComponent(t);
        }
    });

    calendar.render();

    ['branch-filter', 'vet-filter', 'resource-filter', 'type-filter', 'status-filter'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('change', function () { calendar.refetchEvents(); });
    });

    function updateAppointmentDate(info) {
        // Usa horário LOCAL do navegador (corrige bug antigo toISOString() que deslocava +3h UTC)
        var start = info.event.start;
        var date = formatLocalDate(start);
        var time = formatLocalTime(start);
        var duration = info.event.end ? Math.max(15, Math.round((info.event.end - start) / 60000)) : undefined;
        var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        fetch('/appointments/' + info.event.id + '/reschedule', {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ date: date, time: time, duration: duration })
        })
        .then(async function (response) {
            if (!response.ok) {
                var body = await response.json().catch(function () { return {}; });
                info.revert();
                if (typeof Swal !== 'undefined') {
                    Swal.fire('Conflito de Agenda', body.message || 'Não foi possível reagendar para este horário.', 'warning');
                }
            }
        })
        .catch(function () {
            info.revert();
        });
    }
});
</script>
@endpush
@endif
