@extends('portal.layouts.app', ['title' => 'Pedido #' . $order->order_number])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4">
    <a href="{{ route('portal.orders.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Meus Pedidos
    </a>
</div>

<div class="max-w-3xl mx-auto space-y-5">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-gray-100">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Pedido #{{ $order->order_number }}</h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    Realizado em {{ $order->created_at?->format('d/m/Y H:i') }} &middot; {{ $order->fulfillmentLabel() }}
                    @if($order->branch) &middot; {{ $order->branch->name }} @endif
                </p>
            </div>
            <span id="orderStatusBadge" class="px-3 py-1 rounded-full text-xs font-semibold {{ $order->isPaid() ? 'bg-green-100 text-green-800' : (in_array($order->status, ['cancelled', 'expired'], true) ? 'bg-gray-200 text-gray-700' : 'bg-amber-100 text-amber-800') }}">
                {{ $order->statusLabel() }}
            </span>
        </div>

        @if($order->status === \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW)
            <div class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
                <i class="fas fa-truck mr-1" aria-hidden="true"></i>
                Seu pedido está aguardando conferência rápida do endereço pela equipe. Assim que aprovado, o código PIX será liberado aqui e enviado pelo WhatsApp.
            </div>
        @endif

        @if($order->status === \App\Models\OnlineOrder::STATUS_AWAITING_PAYMENT && $order->pix_qr_code)
            <div class="mt-5 rounded-2xl bg-green-50 border border-green-200 p-5 text-center">
                <h2 class="text-base font-bold text-green-900 mb-2"><i class="fas fa-qrcode mr-1" aria-hidden="true"></i> Pague via PIX</h2>
                @if($order->pix_expires_at)
                    <p class="text-xs text-green-700 mb-3">Reserva válida até {{ $order->pix_expires_at->format('d/m/Y H:i') }}</p>
                @endif
                @if($order->pix_qr_code_base64)
                    <img src="data:image/png;base64,{{ $order->pix_qr_code_base64 }}" alt="QR Code PIX do pedido #{{ $order->order_number }}" width="192" height="192" decoding="async" class="w-48 h-48 mx-auto rounded-xl bg-white p-2 border mb-3">
                @endif
                <div class="flex items-center gap-2 max-w-lg mx-auto">
                    <label for="pixCodeInput" class="sr-only">Código PIX copia e cola</label>
                    <input type="text" readonly id="pixCodeInput" aria-label="Código PIX copia e cola" value="{{ $order->pix_qr_code }}"
                           class="flex-1 rounded-xl border border-green-300 bg-white px-3 py-2 min-h-[44px] text-xs font-mono">
                    <button type="button" onclick="navigator.clipboard?.writeText(document.getElementById('pixCodeInput').value); this.textContent='Copiado!'; var st=document.getElementById('pixCopyStatus'); if(st) st.textContent='Código PIX copiado para a área de transferência.';"
                            class="px-4 py-2 min-h-[44px] rounded-xl text-white text-xs font-semibold shrink-0" style="background: {{ $primary }}">
                        Copiar PIX
                    </button>
                </div>
                <p id="pixCopyStatus" role="status" aria-live="polite" class="sr-only"></p>
            </div>
        @endif

        <div class="mt-5">
            <h2 class="text-sm font-bold uppercase tracking-wide text-gray-500 mb-3">Itens do Pedido</h2>
            <div class="divide-y divide-gray-100">
                @foreach($order->items as $item)
                    <div class="py-3 flex items-start justify-between gap-4 text-sm">
                        <div>
                            <p class="font-semibold text-gray-800">{{ $item->description }}</p>
                            <p class="text-xs text-gray-500">
                                Qtd: {{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ',') }} {{ $item->unit ?: 'un' }}
                                &times; R$ {{ number_format((float) $item->unit_price, 2, ',', '.') }}
                                @if($item->pet) &middot; Pet: {{ $item->pet->name }} @endif
                                @if($item->scheduled_date) &middot; Agendado: {{ $item->scheduled_date->format('d/m/Y') }} {{ $item->scheduled_time }} @endif
                            </p>
                        </div>
                        <span class="font-bold text-gray-800 whitespace-nowrap">R$ {{ number_format((float) $item->subtotal, 2, ',', '.') }}</span>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 space-y-1.5 text-sm">
                <div class="flex justify-between text-gray-600">
                    <span>Subtotal</span>
                    <span>R$ {{ number_format((float) $order->subtotal, 2, ',', '.') }}</span>
                </div>
                @if((float) $order->delivery_fee > 0)
                    <div class="flex justify-between text-gray-600">
                        <span>Taxa de entrega</span>
                        <span>R$ {{ number_format((float) $order->delivery_fee, 2, ',', '.') }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-lg font-bold text-gray-800 pt-2 border-t border-gray-100">
                    <span>Total</span>
                    <span style="color: {{ $primary }}">R$ {{ number_format((float) $order->total, 2, ',', '.') }}</span>
                </div>
            </div>
        </div>

        <div class="mt-5 pt-4 border-t border-gray-100 flex items-center justify-between flex-wrap gap-3">
            @if($order->invoice)
                <a href="{{ route('portal.invoices.download', $order->invoice->id) }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-gray-300 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-file-pdf text-red-600" aria-hidden="true"></i> Baixar Fatura / Comprovante
                </a>
            @endif

            @if($canCancel)
                <form method="POST" action="{{ route('portal.orders.cancel', $order->id) }}" class="m-0"
                      onsubmit="return confirm('Deseja realmente cancelar este pedido?');">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-red-200 bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">
                        <i class="fas fa-times" aria-hidden="true"></i> Cancelar Pedido
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if($order->statusHistories->isNotEmpty())
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide text-gray-500 mb-3">Acompanhamento do Pedido</h2>
            <div class="space-y-2.5 text-xs">
                @foreach($order->statusHistories as $h)
                    <div class="flex items-start justify-between gap-2 pb-2 border-b border-gray-100 last:border-0">
                        <div>
                            <strong class="text-gray-800">{{ \App\Models\OnlineOrder::statusLabels()[$h->to_status] ?? $h->to_status }}</strong>
                            @if($h->notes)
                                <p class="text-gray-500 mt-0.5">{{ $h->notes }}</p>
                            @endif
                        </div>
                        <span class="text-[#5C6760] whitespace-nowrap">{{ $h->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
