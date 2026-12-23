@extends('layouts.adminlte', ['title' => 'Consulta'])

@section('content')
@php
    $tutor = $appointment->pet?->tutors?->first();
    $horaFmt = $appointment->time instanceof \Carbon\CarbonInterface
        ? $appointment->time->format('H:i')
        : substr((string) ($appointment->time ?? '--:--'), 0, 5);
    $modalLabel = ($appointment->pet->name ?? 'Pet') . ' — ' . $appointment->type_label . ' (' . ($appointment->date?->format('d/m/Y') ?? '') . ' ' . $horaFmt . ')';
@endphp
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
        <h3 class="card-title mb-0">{{ $appointment->type_label }} — {{ $appointment->date->format('d/m/Y') }}</h3>
        <div class="mt-2 mt-sm-0">
            @if($appointment->type === 'grooming' && $tutor)
                <button type="button" onclick="openGroomingWhatsAppModal({{ $appointment->id }}, {{ $tutor->id }})" class="btn btn-sm btn-success mr-1">
                    <i class="fab fa-whatsapp mr-1"></i> Enviar WhatsApp
                </button>
            @endif
            <button type="button" onclick="openManualNotifyModal('appointment', {{ $appointment->id }}, {{ json_encode($modalLabel) }}, '')" class="btn btn-sm bg-teal text-white">
                <i class="fas fa-user-check mr-1"></i> Marcar como Notificado Manualmente
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <table class="table table-borderless">
                    <tr><td><strong>Pet:</strong></td><td>{{ $appointment->pet->name ?? '-' }}</td></tr>
                    <tr>
                        <td><strong>Tutor:</strong></td>
                        <td>
                            @if($tutor)
                                {{ $tutor->name }}
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                    <tr><td><strong>Profissional:</strong></td><td>{{ $appointment->vet->name ?? $appointment->groomer->name ?? '-' }}</td></tr>
                    <tr><td><strong>Data/Hora:</strong></td><td>{{ $appointment->date->format('d/m/Y') }} às {{ $horaFmt }}</td></tr>
                    <tr><td><strong>Tipo:</strong></td><td>{{ $appointment->type_label }}</td></tr>
                    <tr>
                        <td><strong>Status:</strong></td>
                        <td>
                            @php
                                $statusColors = [
                                    'scheduled' => 'badge badge-primary',
                                    'confirmed' => 'badge badge-success',
                                    'checked_in' => 'badge badge-info',
                                    'waiting' => 'badge badge-info',
                                    'in_progress' => 'badge badge-warning',
                                    'completed' => 'badge badge-secondary',
                                    'delivered' => 'badge badge-teal',
                                    'cancelled' => 'badge badge-danger',
                                    'no_show' => 'badge badge-dark'
                                ];
                            @endphp
                            <span class="{{ $statusColors[$appointment->status] ?? 'badge badge-secondary' }}">
                                {{ $appointment->status_label }}
                            </span>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        @if($appointment->reason)
        <div class="mt-3">
            <strong>Motivo:</strong>
            <p>{!! $appointment->reason !!}</p>
        </div>
        @endif

        @if($appointment->services->count() > 0)
        <div class="mt-4">
            <strong>Serviços:</strong>
            <table class="table table-striped mt-2">
                <thead>
                    <tr>
                        <th>Serviço</th>
                        <th class="text-center">Qtd</th>
                        <th class="text-right">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($appointment->services as $service)
                    <tr>
                        <td>{{ $service->service->name }}</td>
                        <td class="text-center">{{ $service->quantity }}</td>
                        <td class="text-right">R$ {{ number_format($service->price, 2, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="text-right"><strong>Total:</strong></td>
                        <td class="text-right"><strong>R$ {{ number_format($appointment->services->sum('price'), 2, ',', '.') }}</strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @endif

        {{-- Histórico de Notificações ao Tutor (Manual e WhatsApp) --}}
        <hr>
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
            <h5 class="mb-0"><i class="fas fa-bell mr-1 text-teal"></i> Histórico de Notificações ao Tutor ({{ $appointment->reminders->count() }})</h5>
            <div>
                @include('vaccination-center._contact_status_badge', [
                    'reminders' => $appointment->reminders,
                    'showUndo' => false,
                ])
            </div>
        </div>
        @if($appointment->reminders->count() > 0)
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>Data / Hora</th>
                            <th>Canal</th>
                            <th>Situação</th>
                            <th>Responsável</th>
                            <th>Detalhes</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($appointment->reminders->sortByDesc('id') as $rem)
                        <tr>
                            <td>{{ ($rem->sent_at ?? $rem->created_at)?->format('d/m/Y \à\s H:i') }}</td>
                            <td>
                                @if($rem->is_manual_notification)
                                    <span class="badge bg-teal text-white"><i class="fas fa-user-check mr-1"></i>Manual ({{ $rem->destination ?: 'Clínica' }})</span>
                                @else
                                    <span class="badge badge-success"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</span>
                                @endif
                            </td>
                            <td><span class="badge badge-{{ $rem->status_badge }}">{{ $rem->status_label }}</span></td>
                            <td>{{ $rem->sentByUser?->name ?? 'Automático' }}</td>
                            <td class="small">
                                {{ $rem->message_body ?: '-' }}
                                @if($rem->cancelled_reason)
                                    <br><span class="text-danger">Cancelado: {{ $rem->cancelled_reason }}</span>
                                @endif
                            </td>
                            <td>
                                @if($rem->is_manual_notification && $rem->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED)
                                    <form action="{{ route('vaccination-center.manual-notify.undo', $rem) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-secondary" onclick="return confirm('Desfazer esta marcação manual? O histórico de auditoria será preservado.')">
                                            <i class="fas fa-undo"></i> Desfazer
                                        </button>
                                    </form>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-muted small mb-0">Nenhuma notificação registrada ainda para este agendamento.</p>
        @endif
    </div>
    <div class="card-footer">
        <a href="{{ route('appointments.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Voltar</a>
        @if($appointment->status === 'scheduled' || $appointment->status === 'confirmed')
        <a href="{{ route('medical-records.create') }}?appointment_id={{ $appointment->id }}&pet_id={{ $appointment->pet_id }}" class="btn btn-success">
            <i class="fas fa-file-medical"></i> Iniciar Atendimento
        </a>
        @endif
        <a href="{{ route('appointments.edit', $appointment) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Editar</a>
    </div>
</div>
@include('vaccination-center._modals')
@endsection
