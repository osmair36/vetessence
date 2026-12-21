<div class="bg-blue-50 border border-blue-200 rounded-xl p-8 text-center" data-pix-code="{{ $invoice->pix_code }}">
    <h2 class="text-lg font-bold text-blue-800 mb-4">Pagamento via PIX</h2>
    <div class="mb-4 flex justify-center">
        <img src="{{ $invoice->getQRCodeBase64() }}" alt="QR Code para pagamento via PIX da fatura #{{ $invoice->id }}"
            width="192" height="192" decoding="async"
            class="w-48 h-48" style="image-rendering: pixelated;">
    </div>
    <button type="button" onclick="copyPix()"
        class="portal-btn portal-btn-primary text-white font-semibold min-h-[44px]">
        <i class="fas fa-copy" aria-hidden="true"></i> Copiar código PIX
    </button>
    <p class="text-base text-blue-800 mt-3">Escaneie o QR Code ou copie o código para pagar</p>
</div>
