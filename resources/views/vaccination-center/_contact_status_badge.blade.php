@php
    $remList = collect($reminders ?? [])->filter(fn($r) => $r->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED);
    // Prioriza notificações reais (manual ou WhatsApp enviado/entregue/lido) sobre apenas "prepared" ou "failed"
    $realNotif = $remList
        ->filter(fn($r) => $r->is_manual_notification || $r->is_whatsapp_sent)
        ->sortByDesc(fn($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)
        ->first();
    $latestAny = $realNotif ?? $remList->sortByDesc(fn($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)->first();
    $showUndo = $showUndo ?? true;
@endphp

@if($latestAny && $latestAny->is_manual_notification)
    <span class="badge bg-teal text-white" title="{{ $latestAny->message_body }}">
        <i class="fas fa-user-check mr-1"></i> {{ $latestAny->manual_summary }}
    </span>
    @if($latestAny->sentByUser)
        <small class="d-block text-muted">por {{ $latestAny->sentByUser->name }}</small>
    @endif
    @if($showUndo)
        <form action="{{ route('vaccination-center.manual-notify.undo', $latestAny) }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-link btn-xs p-0 text-muted small" title="Desfazer marcação manual (preserva histórico)" onclick="return confirm('Desfazer esta marcação manual? O registro permanecerá salvo no histórico de auditoria.')">
                <i class="fas fa-undo"></i> desfazer
            </button>
        </form>
    @endif
@elseif($latestAny && $latestAny->is_whatsapp_sent)
    <span class="badge badge-{{ $latestAny->status_badge }}">
        <i class="fab fa-whatsapp mr-1"></i> {{ $latestAny->status_label }}
    </span>
    <small class="d-block text-muted">{{ ($latestAny->sent_at ?? $latestAny->created_at)?->format('d/m/Y \à\s H:i') }}</small>
@elseif(!empty($lastContactAt))
    <span class="badge bg-teal text-white">
        <i class="fas fa-user-check mr-1"></i> Notificado manualmente — {{ $lastContactAt->format('d/m/Y \à\s H:i') }}
    </span>
@elseif($latestAny && $latestAny->status === \App\Models\VaccinationReminder::STATUS_FAILED)
    <span class="badge badge-danger" title="{{ $latestAny->error_message }}">
        <i class="fas fa-exclamation-triangle mr-1"></i> Falha de envio
    </span>
    <small class="d-block text-muted">{{ ($latestAny->sent_at ?? $latestAny->created_at)?->format('d/m/Y H:i') }}</small>
@elseif($latestAny)
    <span class="badge badge-{{ $latestAny->status_badge }}">{{ $latestAny->status_label }}</span>
    <small class="d-block text-muted">{{ ($latestAny->sent_at ?? $latestAny->created_at)?->format('d/m/Y H:i') }}</small>
@else
    <span class="badge badge-light border">Sem contato</span>
@endif
