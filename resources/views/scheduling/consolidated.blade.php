@extends('layouts.adminlte', ['title' => 'Agenda Consolidada da Equipe e Recursos'])

@push('styles')
<style>
    .lane-board {
        display: flex;
        gap: 0.75rem;
        overflow-x: auto;
        padding-bottom: 0.75rem;
    }
    .lane-col {
        min-width: 265px;
        max-width: 310px;
        flex: 0 0 280px;
        background: #f8faf9;
        border: 1px solid #dde6e1;
        border-radius: 0.5rem;
        display: flex;
        flex-direction: column;
    }
    .lane-header {
        padding: 0.65rem 0.75rem;
        border-bottom: 1px solid #dde6e1;
        background: #eef5f1;
        border-radius: 0.5rem 0.5rem 0 0;
    }
    .lane-header-resource {
        background: #eef3f8;
    }
    .lane-body {
        padding: 0.6rem;
        flex: 1;
        min-height: 140px;
    }
    .apt-chip {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #1e6b4a;
        border-radius: 0.375rem;
        padding: 0.5rem 0.6rem;
        margin-bottom: 0.5rem;
        font-size: 0.82rem;
    }
    .apt-chip.status-cancelled, .apt-chip.status-no_show {
        border-left-color: #dc3545;
        opacity: 0.72;
    }
    .apt-chip.status-in_progress {
        border-left-color: #d97706;
    }
    .apt-chip.status-completed {
        border-left-color: #6c757d;
    }
    .block-chip {
        background: #fff5f5;
        border: 1px dashed #dc3545;
        border-radius: 0.375rem;
        padding: 0.45rem 0.6rem;
        margin-bottom: 0.5rem;
        font-size: 0.8rem;
        color: #991b1b;
    }
</style>
@endpush

@section('content')
@php
    $m = $board['metrics'];
@endphp
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:.5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-columns text-success mr-1"></i> Agenda Consolidada — Equipe e Recursos
            </h4>
            <small class="text-muted">Visão simultânea de veterinários, especialistas, banho &amp; tosa, salas, consultórios e equipamentos com indicadores operacionais.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap:.4rem;">
            <a href="{{ route('appointments.create', ['date' => $date]) }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus mr-1"></i> Novo Agendamento
            </a>
            <a href="{{ route('appointments.flow-board', ['date' => $date]) }}" class="btn btn-outline-info btn-sm">
                <i class="fas fa-stream mr-1"></i> Painel de Fluxo
            </a>
            @can('resources.view')
                <a href="{{ route('clinic-resources.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-door-open mr-1"></i> Salas e Recursos
                </a>
            @endcan
            @can('waitlist.view')
                <a href="{{ route('waitlist.index') }}" class="btn btn-outline-warning btn-sm">
                    <i class="fas fa-hourglass-half mr-1"></i> Lista de Espera ({{ $m['waitlist_active'] }})
                </a>
            @endcan
        </div>
    </div>

    {{-- Painel Operacional (KPIs do dia) --}}
    <div class="row mb-3">
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-success h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Taxa de Ocupação</div>
                    <div class="h4 mb-0 font-weight-bold text-success">{{ number_format($m['occupancy_pct'], 1, ',', '.') }}%</div>
                    <div class="small text-muted">Ociosidade: {{ intdiv($m['idle_minutes'], 60) }}h{{ str_pad((string) ($m['idle_minutes'] % 60), 2, '0', STR_PAD_LEFT) }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-primary h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Ativos / Total</div>
                    <div class="h4 mb-0 font-weight-bold text-primary">{{ $m['active'] }} <small class="text-muted">/ {{ $m['total'] }}</small></div>
                    <div class="small text-muted">Encaixes: {{ $m['fit_ins'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-warning h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Em Andamento</div>
                    <div class="h4 mb-0 font-weight-bold text-warning">{{ $m['in_progress'] }}</div>
                    <div class="small text-muted">Check-in / Espera: {{ $m['waiting'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-danger h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Atrasos Agora</div>
                    <div class="h4 mb-0 font-weight-bold {{ $m['delayed'] > 0 ? 'text-danger' : 'text-dark' }}">{{ $m['delayed'] }}</div>
                    <div class="small text-muted">Faltas: {{ $m['no_show'] }} · Canc.: {{ $m['cancelled'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-info h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Concluídos</div>
                    <div class="h4 mb-0 font-weight-bold text-info">{{ $m['completed'] }}</div>
                    <div class="small text-muted">Fila de espera: {{ $m['waitlist_active'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6 mb-2">
            <div class="card mb-0 border-left border-secondary h-100" style="border-left-width: 4px !important;">
                <div class="card-body py-2 px-3">
                    <div class="small text-muted">Unidades Ativas</div>
                    <div class="h4 mb-0 font-weight-bold">{{ count($m['branch_capacity']) }}</div>
                    <div class="small text-muted">Recursos: {{ $board['resource_lanes']->count() }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Filtros Consolidados --}}
    <div class="card card-outline card-success mb-3">
        <div class="card-body py-2">
            <form method="GET" action="{{ route('schedule.consolidated') }}" class="form-row align-items-end">
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Data</label>
                    <input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm">
                </div>
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Unidade</label>
                    <select name="branch_id" class="form-control form-control-sm">
                        <option value="">Todas</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" {{ (string) ($filters['branch_id'] ?? '') === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Equipe</label>
                    <select name="role_group" class="form-control form-control-sm">
                        <option value="all" {{ ($filters['role_group'] ?? 'all') === 'all' ? 'selected' : '' }}>Toda a Equipe</option>
                        <option value="vets" {{ ($filters['role_group'] ?? '') === 'vets' ? 'selected' : '' }}>Veterinários</option>
                        <option value="groomers" {{ ($filters['role_group'] ?? '') === 'groomers' ? 'selected' : '' }}>Banho &amp; Tosa / Apoio</option>
                    </select>
                </div>
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Especialidade</label>
                    <select name="specialty" class="form-control form-control-sm">
                        <option value="">Todas</option>
                        @foreach($specialties as $sp)
                            <option value="{{ $sp }}" {{ ($filters['specialty'] ?? '') === $sp ? 'selected' : '' }}>{{ $sp }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Recurso / Sala</label>
                    <select name="resource_id" class="form-control form-control-sm">
                        <option value="">Todos</option>
                        @foreach($resources as $r)
                            <option value="{{ $r->id }}" {{ (string) ($filters['resource_id'] ?? '') === (string) $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Busca</label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Pet, tutor...">
                        <div class="input-group-append">
                            <button type="submit" class="btn btn-success"><i class="fas fa-search"></i></button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Faixas Simultâneas — Profissionais --}}
    <div class="card mb-3">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-user-md text-success mr-1"></i> Equipe em {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} ({{ $board['professional_lanes']->count() }} colunas)</h3>
        </div>
        <div class="card-body">
            @if($board['professional_lanes']->isEmpty())
                <p class="text-muted text-center my-3">Nenhum profissional encontrado para os filtros selecionados.</p>
            @else
                <div class="lane-board">
                    @foreach($board['professional_lanes'] as $lane)
                        @php $u = $lane['user']; @endphp
                        <div class="lane-col">
                            <div class="lane-header">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="font-weight-bold text-dark">{{ $u->name }}</div>
                                        <small class="text-muted">
                                            {{ $u->role->name ?? ($u->is_veterinarian ? 'Veterinário(a)' : 'Equipe') }}
                                            @if(is_array($u->specialties) && count($u->specialties) > 0)
                                                · {{ implode(', ', $u->specialties) }}
                                            @endif
                                        </small>
                                    </div>
                                    <span class="badge {{ $lane['occupancy_pct'] >= 80 ? 'badge-danger' : ($lane['occupancy_pct'] >= 40 ? 'badge-warning' : 'badge-success') }}">
                                        {{ number_format($lane['occupancy_pct'], 0) }}%
                                    </span>
                                </div>
                                <div class="mt-1 d-flex justify-content-between align-items-center small">
                                    @if($lane['time_off'])
                                        <span class="badge badge-danger"><i class="fas fa-umbrella-beach mr-1"></i> Em Folga</span>
                                    @elseif($lane['shifts']->isNotEmpty())
                                        <span class="text-muted">
                                            Turno: {{ $lane['shifts']->map(fn($s) => substr((string)$s->start_time, 0, 5) . '–' . substr((string)$s->end_time, 0, 5))->implode(', ') }}
                                        </span>
                                    @else
                                        <span class="text-muted">Expediente padrão</span>
                                    @endif
                                    <a href="{{ route('appointments.create', ['date' => $date, 'vet_id' => $u->id]) }}" class="btn btn-xs btn-outline-success" title="Agendar neste profissional">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                </div>
                            </div>
                            <div class="lane-body">
                                @forelse($lane['appointments'] as $apt)
                                    <div class="apt-chip status-{{ $apt->status }}">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <strong>{{ $apt->time?->format('H:i') }} · {{ $apt->pet->name ?? 'Pet' }}</strong>
                                            @if($apt->is_fit_in)
                                                <span class="badge badge-warning">Encaixe</span>
                                            @endif
                                        </div>
                                        <div class="text-muted small">
                                            {{ $apt->type_label }} · {{ $apt->status_label }}
                                            @if($apt->resource)
                                                <br><i class="fas fa-door-open mr-1"></i>{{ $apt->resource->name }}
                                            @endif
                                        </div>
                                        <div class="mt-1">
                                            <a href="{{ route('appointments.show', $apt) }}" class="small text-primary">Abrir</a>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center text-muted small py-3">Agenda livre</div>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Faixas Simultâneas — Recursos Compartilhados (Salas, Consultórios, Equipamentos) --}}
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h3 class="card-title mb-0"><i class="fas fa-door-open text-primary mr-1"></i> Salas, Consultórios e Equipamentos Compartilhados ({{ $board['resource_lanes']->count() }})</h3>
            @can('resources.manage')
                <a href="{{ route('clinic-resources.index') }}" class="btn btn-xs btn-outline-primary">Gerenciar Recursos</a>
            @endcan
        </div>
        <div class="card-body">
            @if($board['resource_lanes']->isEmpty())
                <p class="text-muted text-center my-3">Nenhum recurso compartilhado cadastrado para os filtros selecionados. <a href="{{ route('clinic-resources.index') }}">Cadastrar salas e equipamentos</a>.</p>
            @else
                <div class="lane-board">
                    @foreach($board['resource_lanes'] as $rlane)
                        @php $r = $rlane['resource']; @endphp
                        <div class="lane-col">
                            <div class="lane-header lane-header-resource">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="font-weight-bold text-dark">{{ $r->name }}</div>
                                        <small class="text-muted">{{ $r->typeLabel() }} · Cap.: {{ $r->capacity }}</small>
                                    </div>
                                    <a href="{{ route('appointments.create', ['date' => $date, 'resource_id' => $r->id]) }}" class="btn btn-xs btn-outline-primary" title="Reservar recurso">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                </div>
                            </div>
                            <div class="lane-body">
                                @foreach($rlane['blocks'] as $blk)
                                    <div class="block-chip">
                                        <strong><i class="fas fa-ban mr-1"></i>Bloqueado</strong>
                                        {{ $blk->start_at->format('H:i') }}–{{ $blk->end_at->format('H:i') }}<br>
                                        {{ $blk->reason }}
                                    </div>
                                @endforeach
                                @forelse($rlane['appointments'] as $apt)
                                    <div class="apt-chip status-{{ $apt->status }}">
                                        <strong>{{ $apt->time?->format('H:i') }} · {{ $apt->pet->name ?? 'Pet' }}</strong>
                                        <div class="text-muted small">
                                            {{ $apt->vet->name ?? $apt->groomer->name ?? '-' }} · {{ $apt->type_label }}
                                        </div>
                                    </div>
                                @empty
                                    @if($rlane['blocks']->isEmpty())
                                        <div class="text-center text-muted small py-3">Recurso disponível</div>
                                    @endif
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Capacidade por Unidade --}}
    @if(!empty($m['branch_capacity']))
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-building mr-1"></i> Capacidade Operacional por Unidade</h3>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-sm table-striped mb-0">
                <thead>
                    <tr>
                        <th>Unidade</th>
                        <th class="text-center">Agendamentos (Dia)</th>
                        <th class="text-center">Ativos</th>
                        <th class="text-center">Recursos Ativos</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($m['branch_capacity'] as $bc)
                        <tr>
                            <td class="font-weight-bold">{{ $bc['branch_name'] }}</td>
                            <td class="text-center">{{ $bc['total_appointments'] }}</td>
                            <td class="text-center font-weight-bold text-success">{{ $bc['active_appointments'] }}</td>
                            <td class="text-center">{{ $bc['resources_count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
