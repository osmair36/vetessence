@extends('layouts.adminlte', ['title' => 'Agenda — Banho & Tosa'])

@section('content')
@include('scheduling._unified_tabs', ['activeTab' => 'grooming', 'selectedDate' => $date])

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-cut mr-2 text-success"></i>Quadro Operacional — Banho &amp; Tosa</h3>
        <div class="card-tools d-flex align-items-center gap-2">
            <form method="GET" class="d-inline-flex align-items-center mr-2">
                <input type="date" name="date" value="{{ $date }}" class="form-control form-control-sm mr-2">
                <button class="btn btn-sm btn-secondary mr-2">Filtrar</button>
            </form>
            <a href="{{ route('grooming-board.print', ['date' => $date]) }}" target="_blank" class="btn btn-secondary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir Dia
            </a>
            <a href="{{ route('grooming-board.pdf', ['date' => $date]) }}" class="btn btn-success btn-sm">
                <i class="fas fa-file-pdf"></i> PDF Dia
            </a>
        </div>
    </div>
    <div class="card-body">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}</div>
        @endif

        <div class="row" id="grooming-board">
            @foreach($statuses as $key => $meta)
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="card card-outline card-{{ $meta['color'] }}">
                    <div class="card-header py-2">
                        <h6 class="card-title mb-0">
                            <span class="badge badge-{{ $meta['color'] }}">{{ $appointments->get($key, collect())->count() }}</span>
                            {{ $meta['label'] }}
                        </h6>
                    </div>
                    <div class="card-body p-2" style="min-height:200px">
                        @foreach($appointments->get($key, collect()) as $appt)
                        @php
                            $tutor = $appt->pet?->tutors?->first();
                            $sub = $appt->relationLoaded('petShopSubscription') ? $appt->petShopSubscription : null;
                            $horaCard = $appt->time ? \Carbon\Carbon::parse($appt->time)->format('H:i') : '--:--';
                            $activeRems = $appt->relationLoaded('reminders')
                                ? $appt->reminders->filter(fn($r) => $r->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED)
                                : collect();
                            $waSent = $activeRems->first(fn($r) => $r->is_whatsapp_sent);
                            $manualSent = $activeRems->first(fn($r) => $r->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED);
                        @endphp
                        <div class="card card-sm mb-2 shadow-sm border-left-{{ $meta['color'] }}">
                            <div class="card-body p-2">
                                <div class="d-flex justify-content-between align-items-start">
                                    <a href="{{ route('appointments.show', $appt) }}" class="text-dark"><strong class="d-block">{{ $appt->pet->name ?? '—' }}</strong></a>
                                    <div class="btn-group btn-group-xs">
                                        @if($tutor)
                                        <button type="button" onclick="openGroomingWhatsAppModal({{ $appt->id }}, {{ $tutor->id }})" class="btn btn-xs {{ $waSent ? 'btn-success' : 'btn-outline-success' }}" title="{{ $waSent ? 'WhatsApp já enviado — clique para reenviar' : 'Enviar Lembrete via WhatsApp' }}">
                                            <i class="fab fa-whatsapp"></i>
                                        </button>
                                        @endif
                                        <button type="button"
                                                onclick="openManualNotifyModal('appointment', {{ $appt->id }}, {{ json_encode(($appt->pet->name ?? 'Pet') . ' — Banho & Tosa (' . \Carbon\Carbon::parse($date)->format('d/m/Y') . ' ' . $horaCard . ')') }}, '')"
                                                class="btn btn-xs {{ $manualSent ? 'bg-teal text-white' : 'btn-outline-info' }}"
                                                title="Marcar como Notificado Manualmente">
                                            <i class="fas fa-user-check"></i>
                                        </button>
                                        <a href="{{ route('grooming.order.print', $appt) }}" target="_blank" class="btn btn-xs btn-default text-dark" title="Imprimir OS Banho & Tosa">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <a href="{{ route('grooming.order.pdf', $appt) }}" class="btn btn-xs btn-default text-danger" title="Baixar PDF OS">
                                            <i class="fas fa-file-pdf"></i>
                                        </a>
                                    </div>
                                </div>
                                @if($sub && $sub->package)
                                    <span class="badge badge-purple mb-1" style="font-size: 0.7rem;">
                                        <i class="fas fa-box-open mr-1"></i>{{ $sub->package->name }}
                                        @if($appt->package_session_number && $sub->total_uses)
                                            ({{ $appt->package_session_number }}/{{ $sub->total_uses }})
                                        @endif
                                    </span>
                                @endif
                                <small class="text-muted d-block">
                                    {{ $tutor->name ?? '' }}<br>
                                    {{ $horaCard }}
                                    @if($appt->groomer) · {{ $appt->groomer->name }} @endif
                                </small>
                                <div class="mt-1">
                                    @include('vaccination-center._contact_status_badge', [
                                        'reminders' => $appt->reminders,
                                    ])
                                </div>
                                <div class="mt-1 d-flex flex-wrap gap-1">
                                    @foreach(array_keys($statuses) as $s)
                                        @if($s !== $key)
                                        <button class="btn btn-xs btn-outline-secondary status-btn"
                                            data-id="{{ $appt->id }}" data-status="{{ $s }}"
                                            title="{{ $statuses[$s]['label'] }}">
                                            {{ $statuses[$s]['label'] }}
                                        </button>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>
@include('vaccination-center._modals')
@endsection

@push('scripts')
<script>
document.querySelectorAll('.status-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const id = this.dataset.id;
        const status = this.dataset.status;
        fetch(`/grooming-board/${id}/status`, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
            body: JSON.stringify({status})
        }).then(r => r.json()).then(d => { if(d.success) location.reload(); });
    });
});
</script>
@endpush
