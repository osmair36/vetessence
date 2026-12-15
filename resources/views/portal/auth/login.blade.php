@extends('portal.layouts.app', ['title' => 'Acessar Portal'])

@push('styles')
<style>
.auth-container {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: calc(100vh - 5rem);
    padding: 2rem 1rem;
    background: linear-gradient(135deg, {{ branding('sidebar_bg', '#051c12') }} 0%, #103524 100%);
}
.otp-code-input {
    letter-spacing: 0.45em;
    font-size: 1.5rem;
    font-weight: 700;
    text-align: center;
}
</style>
@endpush

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $clinicName = branding('clinic_name', 'Amigo Bicho');
    $logoUrl = branding_logo_url();
    $phoneValue = old('phone', session('otp_phone', ''));
    $maskedPhone = session('otp_masked_phone');
    $retryAfter = (int) session('otp_retry_after', 0);
    $showVerifyFirst = session()->has('otp_sent') || $errors->has('code');
@endphp

<div class="auth-container">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-gray-100 p-7 sm:p-9">
        <div class="text-center mb-7">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $clinicName }}" class="mx-auto mb-3 object-contain" style="max-height: 64px; max-width: 180px;">
            @else
                <i class="fas fa-paw text-5xl mb-3" style="color: {{ $primary }}"></i>
            @endif
            <h1 class="text-2xl font-bold text-gray-800">Portal do Tutor</h1>
            <p class="text-sm text-gray-500 mt-1">Acesso rápido e seguro pelo seu WhatsApp cadastrado</p>
        </div>

        @if(session('otp_sent'))
            <div class="mb-5 rounded-xl bg-green-50 border border-green-200 p-4 text-sm text-green-800">
                <div class="flex items-start gap-2.5">
                    <i class="fab fa-whatsapp text-green-600 text-lg mt-0.5"></i>
                    <div>
                        <p class="font-medium">{{ session('otp_sent') }}</p>
                        @if($maskedPhone)
                            <p class="mt-1 text-xs text-green-700">
                                Destino informado: <strong>{{ $maskedPhone }}</strong> &middot; Validade: {{ (int) config('portal.otp.ttl_minutes', 5) }} minutos.
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700">
                @foreach($errors->all() as $error)
                    <div class="flex items-start gap-2">
                        <i class="fas fa-exclamation-circle mt-0.5"></i>
                        <span>{{ $error }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Etapa 1: Solicitar código OTP --}}
        <div id="otp-request-section" class="{{ $showVerifyFirst ? 'hidden' : '' }}">
            <form method="POST" action="{{ route('portal.login.code') }}" id="otp-request-form" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5" for="phone">WhatsApp cadastrado</label>
                    <input
                        id="phone"
                        type="tel"
                        name="phone"
                        value="{{ $phoneValue }}"
                        required
                        autocomplete="tel"
                        inputmode="tel"
                        class="w-full rounded-xl border border-gray-300 px-4 py-3 text-base focus:outline-none focus:ring-2 focus:border-transparent"
                        style="--tw-ring-color: {{ $primary }}"
                        placeholder="(44) 99999-9999"
                    >
                    <p class="mt-1.5 text-xs text-gray-400">Informe DDD + número cadastrado na clínica.</p>
                </div>

                <button
                    type="submit"
                    class="w-full py-3.5 px-4 rounded-xl text-white font-semibold text-base shadow-sm hover:opacity-95 transition flex items-center justify-center gap-2"
                    style="background: {{ $primary }}"
                >
                    <i class="fab fa-whatsapp text-lg"></i>
                    <span>Enviar código pelo WhatsApp</span>
                </button>
            </form>

            <div class="mt-5 pt-4 border-t border-gray-100 text-center">
                <button type="button" id="btn-show-verify" class="text-sm font-medium hover:underline" style="color: {{ $primary }}">
                    Já recebi meu código de 6 dígitos
                </button>
            </div>
        </div>

        {{-- Etapa 2: Validar código de 6 dígitos --}}
        <div id="otp-verify-section" class="{{ $showVerifyFirst ? '' : 'hidden' }}">
            <form method="POST" action="{{ route('portal.login.verify') }}" id="otp-verify-form" class="space-y-4">
                @csrf
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-sm font-medium text-gray-700" for="verify-phone">WhatsApp cadastrado</label>
                        <button type="button" id="btn-change-phone" class="text-xs font-medium hover:underline" style="color: {{ $primary }}">
                            Alterar número
                        </button>
                    </div>
                    <input
                        id="verify-phone"
                        type="tel"
                        name="phone"
                        value="{{ $phoneValue }}"
                        required
                        autocomplete="tel"
                        inputmode="tel"
                        class="w-full rounded-xl border border-gray-300 px-4 py-3 text-base bg-gray-50 focus:bg-white focus:outline-none focus:ring-2"
                        placeholder="(44) 99999-9999"
                    >
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5" for="code">Código de 6 dígitos</label>
                    <input
                        id="code"
                        type="text"
                        name="code"
                        required
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="one-time-code"
                        class="otp-code-input w-full rounded-xl border border-gray-300 px-4 py-3 focus:outline-none focus:ring-2"
                        placeholder="000000"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full py-3.5 px-4 rounded-xl text-white font-semibold text-base shadow-sm hover:opacity-95 transition flex items-center justify-center gap-2"
                    style="background: {{ $primary }}"
                >
                    <i class="fas fa-sign-in-alt"></i>
                    <span>Entrar no Portal</span>
                </button>
            </form>

            <div class="mt-4 pt-4 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                <span>Não recebeu o código?</span>
                <form method="POST" action="{{ route('portal.login.code') }}" class="m-0">
                    @csrf
                    <input type="hidden" name="phone" id="resend-phone" value="{{ $phoneValue }}">
                    <button
                        type="submit"
                        id="btn-resend-otp"
                        data-retry-after="{{ $retryAfter }}"
                        class="font-semibold hover:underline disabled:opacity-50 disabled:cursor-not-allowed"
                        style="color: {{ $primary }}"
                    >
                        Reenviar código
                    </button>
                </form>
            </div>
        </div>

        <div class="mt-6 pt-4 border-t border-gray-100 text-center text-xs text-gray-400">
            <i class="fas fa-shield-alt mr-1"></i>
            Seu acesso permanece conectado por {{ (int) config('portal.session.ttl_days', 30) }} dias neste dispositivo.
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const reqSection = document.getElementById('otp-request-section');
    const verSection = document.getElementById('otp-verify-section');
    const phoneInput = document.getElementById('phone');
    const verifyPhoneInput = document.getElementById('verify-phone');
    const resendPhoneInput = document.getElementById('resend-phone');
    const codeInput = document.getElementById('code');
    const btnShowVerify = document.getElementById('btn-show-verify');
    const btnChangePhone = document.getElementById('btn-change-phone');
    const btnResend = document.getElementById('btn-resend-otp');

    function formatBrPhone(value) {
        const digits = (value || '').replace(/\D/g, '').slice(0, 13);
        if (digits.length <= 2) return digits;
        if (digits.length <= 6) return '(' + digits.slice(0, 2) + ') ' + digits.slice(2);
        if (digits.length <= 10) return '(' + digits.slice(0, 2) + ') ' + digits.slice(2, 6) + '-' + digits.slice(6);
        if (digits.length === 11) return '(' + digits.slice(0, 2) + ') ' + digits.slice(2, 7) + '-' + digits.slice(7);
        return digits;
    }

    [phoneInput, verifyPhoneInput].forEach(function (el) {
        if (!el) return;
        el.addEventListener('input', function () {
            if (!el.value.trim().startsWith('+')) {
                el.value = formatBrPhone(el.value);
            }
            if (resendPhoneInput) resendPhoneInput.value = el.value;
        });
    });

    if (codeInput) {
        codeInput.addEventListener('input', function () {
            codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
        });
    }

    if (btnShowVerify) {
        btnShowVerify.addEventListener('click', function () {
            if (phoneInput && verifyPhoneInput && phoneInput.value) {
                verifyPhoneInput.value = phoneInput.value;
                if (resendPhoneInput) resendPhoneInput.value = phoneInput.value;
            }
            reqSection.classList.add('hidden');
            verSection.classList.remove('hidden');
            if (codeInput) codeInput.focus();
        });
    }

    if (btnChangePhone) {
        btnChangePhone.addEventListener('click', function () {
            if (phoneInput && verifyPhoneInput && verifyPhoneInput.value) {
                phoneInput.value = verifyPhoneInput.value;
            }
            verSection.classList.add('hidden');
            reqSection.classList.remove('hidden');
            if (phoneInput) phoneInput.focus();
        });
    }

    if (btnResend) {
        let remaining = parseInt(btnResend.getAttribute('data-retry-after') || '0', 10);
        if (remaining > 0) {
            btnResend.disabled = true;
            const updateLabel = function () {
                if (remaining <= 0) {
                    btnResend.disabled = false;
                    btnResend.textContent = 'Reenviar código';
                    return;
                }
                btnResend.textContent = 'Reenviar em ' + remaining + 's';
                remaining--;
                setTimeout(updateLabel, 1000);
            };
            updateLabel();
        }
    }
})();
</script>
@endpush
