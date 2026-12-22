@extends('layouts.adminlte', ['title' => 'Lista de Espera e Encaixes'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:.5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-hourglass-half text-warning mr-1"></i> Lista de Espera e Encaixes
            </h4>
            <small class="text-muted">Priorize pacientes aguardando vagas, registre avisos respeitando opt-in LGPD e converta em agendamento com remoção automática da fila.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap:.4rem;">
            @can('schedule.consolidated.view')
                <a href="{{ route('schedule.consolidated') }}" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-columns mr-1"></i> Agenda Consolidada
                </a>
            @endcan
            <a href="{{ route('appointments.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-calendar-alt mr-1"></i> Agendamentos
            </a>
        </div>
    </div>

    @can('waitlist.manage')
    <div class="card card-outline card-warning mb-3">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Incluir Paciente na Lista de Espera</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('waitlist.store') }}" class="form-row align-items-end">
                @csrf
                <div class="form-group col-md-3">
                    <label class="font-weight-bold">Pet *</label>
                    <select name="pet_id" class="form-control form-control-sm" required>
                        <option value="">Selecione...</option>
                        @foreach($pets as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->tutors->first()->name ?? 'Sem tutor' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Profissional Pref.</label>
                    <select name="preferred_vet_id" class="form-control form-control-sm">
                        <option value="">Qualquer</option>
                        @foreach($vets as $v)
                            <option value="{{ $v->id }}">{{ $v->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Tipo *</label>
                    <select name="appointment_type" class="form-control form-control-sm" required>
                        <option value="consulta">Consulta</option>
                        <option value="retorno">Retorno</option>
                        <option value="vacina">Vacina</option>
                        <option value="cirurgia">Cirurgia</option>
                        <option value="exame">Exame</option>
                        <option value="grooming">Banho &amp; Tosa</option>
                    </select>
                </div>
                <div class="form-group col-md-1">
                    <label class="font-weight-bold">Prioridade</label>
                    <select name="priority" class="form-control form-control-sm">
                        <option value="urgent">Urgente</option>
                        <option value="high">Alta</option>
                        <option value="normal" selected>Normal</option>
                        <option value="low">Baixa</option>
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Data / Período</label>
                    <input type="date" name="desired_date" class="form-control form-control-sm mb-1" value="{{ today()->toDateString() }}">
                    <select name="desired_period" class="form-control form-control-sm">
                        <option value="any">Qualquer período</option>
                        <option value="morning">Manhã</option>
                        <option value="afternoon">Tarde</option>
                        <option value="evening">Noite</option>
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Motivo</label>
                    <input type="text" name="reason" class="form-control form-control-sm mb-1" placeholder="Ex.: Encaixe retorno">
                    <button type="submit" class="btn btn-warning btn-sm btn-block font-weight-bold">Adicionar</button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    @if(!empty($suggestedSlots))
    <div class="alert alert-light border mb-3 small">
        <strong><i class="fas fa-bolt text-success mr-1"></i> Vagas livres hoje (sugestão rápida para encaixe):</strong>
        <div class="mt-1 d-flex flex-wrap" style="gap:.5rem;">
            @foreach($suggestedSlots as $s)
                <span class="badge badge-light border p-1">
                    <strong>{{ $s['vet_name'] }}:</strong>
                    {{ collect($s['slots'])->pluck('time')->implode(', ') }}
                </span>
            @endforeach
        </div>
    </div>
    @endif

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem;">
            <h3 class="card-title mb-0"><i class="fas fa-list-ol mr-1"></i> Fila Priorizada</h3>
            <div class="btn-group btn-group-sm">
                <a href="{{ route('waitlist.index', ['status' => 'active']) }}" class="btn {{ $statusFilter === 'active' ? 'btn-dark' : 'btn-outline-secondary' }}">Ativos</a>
                <a href="{{ route('waitlist.index', ['status' => 'scheduled']) }}" class="btn {{ $statusFilter === 'scheduled' ? 'btn-dark' : 'btn-outline-secondary' }}">Convertidos</a>
                <a href="{{ route('waitlist.index', ['status' => 'all']) }}" class="btn {{ $statusFilter === 'all' ? 'btn-dark' : 'btn-outline-secondary' }}">Todos</a>
            </div>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-sm table-hover table-striped mb-0">
                <thead>
                    <tr>
                        <th>Prioridade</th>
                        <th>Pet / Tutor</th>
                        <th>Preferência</th>
                        <th>Data / Período</th>
                        <th>Motivo</th>
                        <th>Status</th>
                        <th class="text-right">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entries as $entry)
                        @php
                            $prioBadge = match ($entry->priority) {
                                'urgent' => 'badge-danger',
                                'high' => 'badge-warning',
                                'normal' => 'badge-info',
                                default => 'badge-secondary',
                            };
                        @endphp
                        <tr>
                            <td><span class="badge {{ $prioBadge }}">{{ $entry->priorityLabel() }}</span></td>
                            <td>
                                <strong>{{ $entry->pet->name ?? '-' }}</strong>
                                <small class="text-muted d-block">{{ $entry->tutor->name ?? '-' }} {{ $entry->tutor?->phone ? '· ' . $entry->tutor->phone : '' }}</small>
                            </td>
                            <td>
                                {{ $entry->preferredVet->name ?? 'Qualquer profissional' }}
                                @if($entry->preferredResource)
                                    <small class="text-muted d-block"><i class="fas fa-door-open"></i> {{ $entry->preferredResource->name }}</small>
                                @endif
                            </td>
                            <td>
                                {{ $entry->desired_date?->format('d/m/Y') ?? 'Flexível' }}
                                <small class="text-muted d-block">{{ $entry->periodLabel() }}</small>
                            </td>
                            <td>{{ $entry->reason ?: '-' }}</td>
                            <td>
                                <span class="badge {{ $entry->status === 'scheduled' ? 'badge-success' : ($entry->status === 'notified' ? 'badge-primary' : 'badge-secondary') }}">
                                    {{ $entry->statusLabel() }}
                                </span>
                                @if($entry->converted_appointment_id)
                                    <small class="d-block"><a href="{{ route('appointments.show', $entry->converted_appointment_id) }}">Consulta #{{ $entry->converted_appointment_id }}</a></small>
                                @endif
                            </td>
                            <td class="text-right">
                                @if(in_array($entry->status, ['waiting', 'notified'], true))
                                    @can('waitlist.manage')
                                        <form method="POST" action="{{ route('waitlist.notify', $entry) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-info" title="Registrar notificação de vaga"><i class="fas fa-bell"></i></button>
                                        </form>
                                        <button type="button" class="btn btn-xs btn-success" data-toggle="modal" data-target="#convertModal-{{ $entry->id }}" title="Converter em Agendamento">
                                            <i class="fas fa-calendar-check mr-1"></i> Agendar
                                        </button>
                                        <form method="POST" action="{{ route('waitlist.cancel', $entry) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-danger" title="Cancelar"><i class="fas fa-times"></i></button>
                                        </form>

                                        <div class="modal fade text-left" id="convertModal-{{ $entry->id }}" tabindex="-1">
                                            <div class="modal-dialog">
                                                <form method="POST" action="{{ route('waitlist.convert', $entry) }}" class="modal-content">
                                                    @csrf
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Efetivar Agendamento — {{ $entry->pet->name ?? 'Pet' }}</h5>
                                                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="form-row">
                                                            <div class="form-group col-md-6">
                                                                <label>Data *</label>
                                                                <input type="date" name="date" class="form-control" value="{{ $entry->desired_date?->format('Y-m-d') ?? today()->toDateString() }}" required>
                                                            </div>
                                                            <div class="form-group col-md-6">
                                                                <label>Horário *</label>
                                                                <input type="time" name="time" class="form-control" value="10:00" required>
                                                            </div>
                                                        </div>
                                                        <div class="form-group">
                                                            <label>Profissional</label>
                                                            <select name="vet_id" class="form-control">
                                                                @foreach($vets as $v)
                                                                    <option value="{{ $v->id }}" {{ $entry->preferred_vet_id == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="form-group">
                                                            <label>Sala / Recurso (opcional)</label>
                                                            <select name="resource_id" class="form-control">
                                                                <option value="">— Nenhum —</option>
                                                                @foreach($resources as $r)
                                                                    <option value="{{ $r->id }}" {{ $entry->preferred_resource_id == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Fechar</button>
                                                        <button type="submit" class="btn btn-success btn-sm">Confirmar Agendamento</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @endcan
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Nenhum item na lista de espera.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($entries->hasPages())
            <div class="card-footer">{{ $entries->links() }}</div>
        @endif
    </div>
</div>
@endsection
