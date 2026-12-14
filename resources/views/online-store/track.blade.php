@extends('layouts.online-store', ['title' => 'Pedido #' . $order->order_number])

@section('content')
<div class="ab-card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:8px;">
        <div>
            <div class="ab-muted">Pedido Online</div>
            <h1 style="margin:2px 0 4px; font-size:1.25rem;">#{{ $order->order_number }}</h1>
            <div class="ab-muted">{{ $order->branch?->name ?? branding('clinic_name') }} • {{ $order->created_at->format('d/m/Y H:i') }}</div>
        </div>
        <span id="orderStatusBadge" class="ab-badge ab-badge-{{ $order->statusBadge() }}" style="font-size:0.86rem; padding:6px 12px;">
            {{ $order->statusLabel() }}
        </span>
    </div>
</div>

{{-- Estado 1: Aguardando conferência manual de entrega (Opção A) --}}
@if($order->status === \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW)
<div class="ab-card" style="border-left: 4px solid var(--ab-warning);">
    <h2 style="margin:0 0 6px; font-size:1.05rem;"><i class="fas fa-map-marked-alt"></i> Conferindo endereço de entrega</h2>
    <p style="margin:0 0 8px;">
        Recebemos seu pedido com opção de <strong>Entrega</strong>. Nossa equipe está validando o endereço informado abaixo.
        Assim que aprovado, você receberá uma mensagem no WhatsApp e o <strong>QR Code PIX</strong> será liberado automaticamente nesta página.
    </p>
    <div style="background:#f9fafb; padding:10px; border-radius:8px; font-size:0.9rem;">
        <strong>Endereço informado:</strong> {{ $order->delivery_address }}
        @if($order->delivery_notes)
            <div class="ab-muted">Obs.: {{ $order->delivery_notes }}</div>
        @endif
    </div>
</div>
@endif

{{-- Estado 2: Aguardando pagamento PIX --}}
@if($order->status === \App\Models\OnlineOrder::STATUS_AWAITING_PAYMENT && $order->pix_qr_code)
<div class="ab-card" style="text-align:center; border: 2px solid var(--ab-primary);">
    <h2 style="margin:0 0 6px; font-size:1.1rem; color:var(--ab-primary);"><i class="fas fa-qrcode"></i> Pague com PIX</h2>
    <p class="ab-muted" style="margin:0 0 12px;">
        Escaneie o QR Code ou copie o código PIX abaixo no aplicativo do seu banco.
    </p>

    @if($order->reserved_until)
        <div class="ab-alert ab-alert-warning" style="display:inline-block; padding:8px 14px; margin-bottom:12px;">
            <i class="fas fa-hourglass-half"></i> Reserva válida até <strong>{{ $order->reserved_until->format('H:i') }}</strong>
            <span id="countdownTimer"></span>
        </div>
    @endif

    @if($order->pix_qr_code_base64)
        <div style="margin:10px auto;">
            <img src="{{ $order->pix_qr_code_base64 }}" alt="QR Code PIX" style="max-width:240px; width:100%; border:1px solid var(--ab-border); border-radius:10px; padding:8px; background:#fff;">
        </div>
    @endif

    <div style="max-width:480px; margin:12px auto 0; text-align:left;">
        <label class="ab-label">PIX Copia e Cola</label>
        <textarea id="pixCopyCode" class="ab-textarea" rows="3" readonly style="font-family:monospace; font-size:0.8rem;">{{ $order->pix_qr_code }}</textarea>
        <button type="button" class="ab-btn ab-btn-primary ab-btn-block" style="margin-top:8px;" onclick="copyPixCode()">
            <i class="fas fa-copy"></i> <span id="copyBtnText">Copiar código PIX</span>
        </button>
    </div>

    <div class="ab-price" style="margin-top:14px; font-size:1.3rem;">
        Total a pagar: R$ {{ number_format((float)$order->total, 2, ',', '.') }}
    </div>
</div>
@endif

{{-- Estado 3: Pago / Em andamento / Concluído --}}
@if($order->isPaid())
<div class="ab-alert ab-alert-success">
    <i class="fas fa-check-circle"></i>
    <strong>Pagamento PIX confirmado{{ $order->paid_at ? ' em ' . $order->paid_at->format('d/m/Y \à\s H:i') : '' }}!</strong>
    Seus produtos e agendamentos já estão confirmados na clínica.
</div>
@endif

{{-- Estado 4: Pagamento atrasado --}}
@if($order->status === \App\Models\OnlineOrder::STATUS_PAID_LATE)
<div class="ab-alert ab-alert-warning">
    <i class="fas fa-exclamation-triangle"></i>
    <strong>Pagamento recebido após o prazo de reserva.</strong> Nossa equipe foi notificada para confirmar disponibilidade ou realizar o estorno com você pelo WhatsApp.
</div>
@endif

{{-- Estado 5: Expirado / Cancelado --}}
@if(in_array($order->status, [\App\Models\OnlineOrder::STATUS_EXPIRED, \App\Models\OnlineOrder::STATUS_CANCELLED], true))
<div class="ab-alert ab-alert-danger">
    <i class="fas fa-times-circle"></i>
    <strong>{{ $order->statusLabel() }}.</strong>
    @if($order->cancellation_reason)
        <div>{{ $order->cancellation_reason }}</div>
    @endif
</div>
@endif

{{-- Resumo dos Itens --}}
<div class="ab-card">
    <h2 style="margin:0 0 10px; font-size:1rem;">Itens do Pedido</h2>
    @foreach($order->items as $item)
        <div style="display:flex; justify-content:space-between; gap:10px; padding:8px 0; border-top:1px solid var(--ab-border);">
            <div>
                <strong>{{ $item->description }}</strong>
                <div class="ab-muted">
                    @if($item->item_type === 'service')
                        <i class="fas fa-calendar-alt"></i>
                        {{ $item->scheduled_date?->format('d/m/Y') }} às {{ $item->scheduled_time }}
                        @if($item->pet) • Pet: {{ $item->pet->name }} @endif
                        @if($item->appointment_id) • <span style="color:var(--ab-primary);font-weight:600;">Agendamento confirmado</span> @endif
                    @else
                        Qtd: {{ rtrim(rtrim(number_format((float)$item->quantity, 3, ',', '.'), '0'), ',') }} {{ $item->unit }}
                        × R$ {{ number_format((float)$item->unit_price, 2, ',', '.') }}
                    @endif
                </div>
            </div>
            <strong>R$ {{ number_format((float)$item->subtotal, 2, ',', '.') }}</strong>
        </div>
    @endforeach

    <div style="border-top:2px solid var(--ab-border); margin-top:10px; padding-top:10px;">
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
            <span class="ab-muted">Modalidade</span>
            <strong>{{ $order->fulfillmentLabel() }}</strong>
        </div>
        @if((float)$order->delivery_fee > 0)
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
            <span class="ab-muted">Taxa de entrega</span>
            <strong>R$ {{ number_format((float)$order->delivery_fee, 2, ',', '.') }}</strong>
        </div>
        @endif
        <div style="display:flex; justify-content:space-between; font-size:1.1rem; margin-top:6px;">
            <strong>Total</strong>
            <strong class="ab-price">R$ {{ number_format((float)$order->total, 2, ',', '.') }}</strong>
        </div>
    </div>
</div>

{{-- Histórico de Acompanhamento --}}
@if($order->statusHistories->isNotEmpty())
<div class="ab-card">
    <h2 style="margin:0 0 10px; font-size:1rem;">Acompanhamento</h2>
    @foreach($order->statusHistories as $h)
        <div style="padding:6px 0; border-top:1px solid var(--ab-border); font-size:0.88rem;">
            <strong>{{ \App\Models\OnlineOrder::statusLabels()[$h->to_status] ?? $h->to_status }}</strong>
            <span class="ab-muted">• {{ $h->created_at?->format('d/m/Y H:i') }}</span>
            @if($h->notes)
                <div class="ab-muted">{{ $h->notes }}</div>
            @endif
        </div>
    @endforeach
</div>
@endif
@endsection

@push('scripts')
<script>
    function copyPixCode() {
        const el = document.getElementById('pixCopyCode');
        if (!el) return;
        el.select();
        el.setSelectionRange(0, 99999);
        if (navigator.clipboard) {
            navigator.clipboard.writeText(el.value).catch(() => document.execCommand('copy'));
        } else {
            document.execCommand('copy');
        }
        const label = document.getElementById('copyBtnText');
        if (label) {
            label.textContent = 'Código PIX copiado!';
            setTimeout(() => label.textContent = 'Copiar código PIX', 2500);
        }
    }

    @if(in_array($order->status, [\App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW, \App\Models\OnlineOrder::STATUS_AWAITING_PAYMENT], true))
    (function startPolling() {
        const currentStatus = @json($order->status);
        const statusUrl = @json(route('online-store.order.status', ['orderToken' => $order->public_token]));
        const reservedUntil = @json($order->reserved_until?->toIso8601String());

        if (reservedUntil) {
            const target = new Date(reservedUntil).getTime();
            const timerEl = document.getElementById('countdownTimer');
            setInterval(() => {
                const diff = Math.max(0, Math.floor((target - Date.now()) / 1000));
                const m = String(Math.floor(diff / 60)).padStart(2, '0');
                const s = String(diff % 60).padStart(2, '0');
                if (timerEl) timerEl.textContent = ` (${m}:${s})`;
            }, 1000);
        }

        setInterval(async () => {
            try {
                const r = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                if (d.success && d.status !== currentStatus) {
                    window.location.reload();
                }
            } catch (e) {}
        }, 12000);
    })();
    @endif
</script>
@endpush
