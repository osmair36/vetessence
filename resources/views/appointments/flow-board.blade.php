@extends('layouts.adminlte', ['title' => 'Painel de Fluxo'])

@push('styles')
<style>
    .kanban-board {
        overflow-x: auto;
        display: flex;
        gap: 0.75rem;
        padding-bottom: 1rem;
        min-height: 65vh;
    }
    .kanban-column {
        min-width: 245px;
        max-width: 280px;
        flex: 1;
        background: #f4f6f9;
        border-radius: 0.5rem;
        padding: 0.65rem;
    }
    .kanban-column-header {
        font-weight: 700;
        font-size: 0.85rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid #dee2e6;
        margin-bottom: 0.65rem;
    }
    .kanban-card {
        background: #fff;
        border-radius: 0.375rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        padding: 0.65rem;
        margin-bottom: 0.65rem;
        border-left: 4px solid #1e6b4a;
    }
    .kanban-card.is-delayed {
        border-left-color: #dc3545;
    }
    .kanban-card .card-title {
        float: none;
        width: 100%;
        font-weight: 700;
        font-size: 0.88rem;
        margin-bottom: 0.35rem;
    }
    .kanban-card .card-meta {
        font-size: 0.78rem;
        color: #6c757d;
    }
    .kanban-card .card-actions {
        margin-top: 0.5rem;
        display: flex;
        gap: 0.25rem;
        flex-wrap: wrap;
    }
</style>
@endpush

@section('content')
@php
    $statusLabels = [
        'scheduled' => 'Agendado',
        'confirmed' => 'Confirmado',
        'checked_in' => 'Check-in',
        'waiting' => 'Aguardando',
        'in_progress' => 'Em Andamento',
        'completed' => 'Concluído',
        'cancelled' => 'Cancelado',
        'no_show' => 'Faltou',
    ];
    $nextTransitions = [
        'scheduled' => ['confirmed', 'checked_in', 'cancelled', 'no_show'],
        'confirmed' => ['checked_in', 'waiting', 'in_progress', 'cancelled', 'no_show'],
        'checked_in' => ['waiting', 'in_progress', 'cancelled'],
        'waiting' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => ['scheduled'],
        'no_show' => ['scheduled'],
    ];
@endphp

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem;">
        <h3 class="card-title mb-0"><i class="fas fa-stream mr-1 text-primary"></i> Painel de Fluxo — Agendamentos</h3>
        <form method="GET" action="{{ route('appointments.flow-board') }}" class="form-inline" style="gap:.4rem;">
            <input type="date" name="date" value="{{ $date ?? today()->toDateString() }}" class="form-control form-control-sm">
            <button type="submit" class="btn btn-sm btn-primary">Ver Dia</button>
            @can('schedule.consolidated.view')
                <a href="{{ route('schedule.consolidated', ['date' => $date ?? today()->toDateString()]) }}" class="btn btn-sm btn-outline-success">
                    <i class="fas fa-columns mr-1"></i> Agenda Consolidada
                </a>
            @endcan
        </form>
    </div>
    <div class="card-body">
        <div class="kanban-board">
            @foreach($statuses as $status)
                @php $appointmentsList = $appointments[$status] ?? collect(); @endphp
                <div class="kanban-column">
                    <div class="kanban-column-header">
                        {{ $statusLabels[$status] ?? ucfirst($status) }}
                        <span class="badge badge-secondary float-right">{{ $appointmentsList->count() }}</span>
                    </div>
                    @forelse($appointmentsList as $appointment)
                        @php
                            $isDelayed = in_array($status, ['scheduled', 'confirmed', 'checked_in', 'waiting'], true)
                                && $appointment->scheduled_at
                                && $appointment->scheduled_at->lt(now());
                        @endphp
                        <div class="kanban-card {{ $isDelayed ? 'is-delayed' : '' }}">
                            <div class="card-title d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-paw text-success mr-1"></i>{{ $appointment->pet->name ?? 'Pet' }}</span>
                                @if($isDelayed)
                                    <span class="badge badge-danger">Atraso</span>
                                @elseif($appointment->is_fit_in)
                                    <span class="badge badge-warning">Encaixe</span>
                                @endif
                            </div>
                            <div class="card-meta">
                                <div><i class="far fa-clock mr-1"></i>{{ $appointment->time ? $appointment->time->format('H:i') : '-' }} ({{ $appointment->duration ?? 30 }} min)</div>
                                <div><i class="fas fa-user-md mr-1"></i>{{ $appointment->vet->name ?? $appointment->groomer->name ?? 'Sem profissional' }}</div>
                                @if($appointment->resource || $appointment->room)
                                    <div><i class="fas fa-door-open mr-1"></i>{{ $appointment->resource->name ?? $appointment->room }}</div>
                                @endif
                            </div>
                            <div class="card-actions">
                                @foreach(($nextTransitions[$status] ?? []) as $next)
                                    <form action="{{ route('appointments.update-status', $appointment) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $next }}">
                                        <button type="submit" class="btn btn-xs btn-outline-secondary" title="Mover para {{ $statusLabels[$next] ?? $next }}">
                                            <i class="fas fa-arrow-right"></i> {{ $statusLabels[$next] ?? $next }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="text-muted text-center small my-3">Nenhum agendamento</p>
                    @endforelse
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
