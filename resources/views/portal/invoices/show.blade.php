@extends('portal.layouts.app', ['title' => 'Fatura #' . $invoice->id])

@section('content')
<div class="mb-6">
    <a href="{{ route('portal.invoices.index') }}" class="text-base text-[#163026] hover:underline touch-target-sm inline-flex items-center gap-1.5 font-semibold">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Faturas
    </a>
</div>

<div class="max-w-2xl mx-auto portal-card p-8 sm:p-10 portal-fade-in">
    <div class="flex items-start justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Fatura #{{ $invoice->id }}</h1>
            <span class="portal-badge mt-2
                {{ $invoice->status === 'paid' ? 'bg-green-100 text-green-700' : '' }}
                {{ $invoice->status === 'pending' ? 'bg-yellow-100 text-yellow-700' : '' }}
                {{ $invoice->status === 'overdue' ? 'bg-red-100 text-red-700' : '' }}
                {{ $invoice->status === 'cancelled' ? 'bg-gray-100 text-gray-600' : '' }}">
                {{ $invoice->status === 'paid' ? 'Pago' : ($invoice->status === 'pending' ? 'Pendente' : ($invoice->status === 'overdue' ? 'Vencido' : 'Cancelado')) }}
            </span>
        </div>
        <a href="{{ route('portal.invoices.download', $invoice->id) }}"
           class="portal-btn portal-btn-secondary text-base min-h-[44px]">
            <i class="fas fa-download" aria-hidden="true"></i>
            Download PDF
        </a>
    </div>

    <div class="space-y-4 text-base mb-8">
        <div class="flex justify-between py-3 border-b border-gray-100">
            <span class="text-gray-500">Data de emissão</span>
            <span class="font-semibold text-gray-800">{{ $invoice->created_at->format('d/m/Y') }}</span>
        </div>
        @if($invoice->due_date)
        <div class="flex justify-between py-3 border-b border-gray-100">
            <span class="text-gray-500">Vencimento</span>
            <span class="font-semibold text-gray-800">{{ \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') }}</span>
        </div>
        @endif
        @if($invoice->pet)
        <div class="flex justify-between py-3 border-b border-gray-100">
            <span class="text-gray-500">Pet</span>
            <span class="font-semibold text-gray-800">{{ $invoice->pet->name }}</span>
        </div>
        @endif
        <div class="flex justify-between py-3 text-2xl font-bold">
            <span class="text-gray-700">Valor total</span>
            <span class="text-gray-800">R$ {{ number_format($invoice->amount ?? $invoice->total, 2, ',', '.') }}</span>
        </div>
    </div>

    @if(in_array($invoice->status, ['pending', 'overdue']))
    <div id="payment-feedback" role="status" aria-live="polite" class="hidden mb-4 portal-alert portal-alert--success"></div>
    <div id="payment-error" role="alert" class="hidden mb-4 portal-alert portal-alert--danger"></div>
    <div id="payment-root">
        @if($hasPixPortal && $invoice->pix_code)
            @include('portal.invoices._pix', ['invoice' => $invoice])
        @endif

        @if($hasPortalGateway ?? false)
        <div class="mt-4 text-center">
            <button type="button" onclick="startCheckout()" id="checkout-btn"
                class="portal-btn portal-btn-primary text-white font-semibold text-lg px-8 py-3 min-h-[48px]">
                <i class="fas fa-credit-card" aria-hidden="true"></i> Pagar Online
            </button>
        </div>
        @endif
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function showPaymentMessage(type, message) {
    const okEl = document.getElementById('payment-feedback');
    const errEl = document.getElementById('payment-error');
    if (okEl) { okEl.classList.add('hidden'); okEl.textContent = ''; }
    if (errEl) { errEl.classList.add('hidden'); errEl.textContent = ''; }
    const target = type === 'error' ? errEl : okEl;
    if (target) {
        target.textContent = message;
        target.classList.remove('hidden');
    }
}

function copyPix() {
    const pixDiv = document.querySelector('[data-pix-code]');
    const code = pixDiv ? pixDiv.getAttribute('data-pix-code') : '';
    if (code && navigator.clipboard) {
        navigator.clipboard.writeText(code).then(() => {
            showPaymentMessage('success', 'Código PIX copiado para a área de transferência.');
        }).catch(() => {
            showPaymentMessage('error', 'Não foi possível copiar automaticamente o código PIX.');
        });
    }
}

function startCheckout() {
    const btn = document.getElementById('checkout-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Processando...';

    fetch('{{ route('portal.invoices.checkout', $invoice->id) }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(data => {
        if (data.redirect_url) {
            window.location.href = data.redirect_url;
        } else if (data.pix_code) {
            document.getElementById('payment-root').innerHTML = data.pix_code;
            showPaymentMessage('success', 'QR Code PIX gerado com sucesso.');
        } else {
            showPaymentMessage('error', data.message || 'Erro ao processar pagamento.');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-credit-card" aria-hidden="true"></i> Pagar Online';
        }
    })
    .catch(err => {
        showPaymentMessage('error', 'Erro ao processar pagamento. Tente novamente.');
        console.error(err);
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-credit-card" aria-hidden="true"></i> Pagar Online';
    });
}
</script>
@endpush
