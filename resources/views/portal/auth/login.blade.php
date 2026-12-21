@extends('portal.layouts.app', ['title' => 'Acessar Portal', 'isAuthPage' => true])

@push('styles')
<style>
.auth-shell {
    min-height: calc(100vh - 4.75rem);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1rem 3rem;
    background:
        radial-gradient(circle at 12% 18%, rgba(124, 154, 136, 0.16), transparent 46%),
        radial-gradient(circle at 88% 82%, rgba(157, 79, 48, 0.1), transparent 44%),
        var(--ab-cream-50, #FAF8F4);
}
.auth-grid {
    width: 100%;
    max-width: 960px;
    display: grid;
    grid-template-columns: 1fr;
    background: #FFFFFF;
    border: 1px solid var(--ab-sand-200, #E4DCCE);
    border-radius: 24px;
    box-shadow: var(--ab-shadow-lg, 0 20px 48px rgba(22, 48, 38, 0.12));
    overflow: hidden;
}
@media (min-width: 860px) {
    .auth-grid {
        grid-template-columns: 1.02fr 1fr;
    }
}
.auth-aside {
    background: linear-gradient(155deg, #163026 0%, #264E3F 100%);
    color: #FAF8F4;
    padding: 2.5rem;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
    overflow: hidden;
}
.auth-aside::after {
    content: "";
    position: absolute;
    bottom: -60px;
    right: -60px;
    width: 240px;
    height: 240px;
    border-radius: 9999px;
    background: radial-gradient(circle, rgba(242, 236, 225, 0.16) 0%, transparent 70%);
    pointer-events: none;
}
.otp-code-input {
    letter-spacing: 0.42em;
    font-size: 1.6rem;
    font-weight: 700;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
</style>
@endpush

@section('content')
@php
    $clinicName = branding('clinic_name', 'Amigo Bicho');
    $logoUrl = branding_logo_url();
    $phoneValue = old('phone', session('otp_phone', ''));
    $maskedPhone = session('otp_masked_phone');
    $retryAfter = (int) session('otp_retry_after', 0);
    $showVerifyFirst = session()->has('otp_sent') || $errors->has('code');
@endphp

<div class="auth-shell">
    <div class="auth-grid portal-fade-in">
        {{-- Painel Editorial de Confiança (Desktop) --}}
        <aside class="auth-aside hidden md:flex" aria-label="Informações de segurança do Portal">
            <div class="relative z-10">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-semibold tracking-wider uppercase text-[#FAF8F4] mb-6">
                    <i class="fab fa-whatsapp text-sm" aria-hidden="true"></i>
                    Acesso sem senha via WhatsApp
                </span>

                <p class="font-display text-3xl leading-tight text-[#FAF8F4] mb-4">
                    A saúde do seu pet acompanhada com cuidado e clareza.
                </p>
                <p class="text-sm text-[#FAF8F4]/85 leading-relaxed mb-8">
                    Consulte carteiras de vacinação, exames liberados em PDF, agendamentos, pedidos e receitas veterinárias em um ambiente exclusivo da {{ $clinicName }}.
                </p>

                <ul class="space-y-3.5 text-sm text-[#FAF8F4]/90">
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-full bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fas fa-shield-alt text-xs" aria-hidden="true"></i>
                        </span>
                        <span>Código único de 6 dígitos enviado exclusivamente ao seu WhatsApp cadastrado.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-full bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fas fa-file-medical text-xs" aria-hidden="true"></i>
                        </span>
                        <span>Documentos clínicos liberados com privacidade e isolamento total por tutor.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="w-6 h-6 rounded-full bg-white/15 flex items-center justify-center shrink-0 mt-0.5">
                            <i class="fas fa-clock text-xs" aria-hidden="true"></i>
                        </span>
                        <span>Sessão segura válida por {{ (int) config('portal.session.ttl_days', 30) }} dias neste dispositivo.</span>
                    </li>
                </ul>
            </div>

            <div class="relative z-10 pt-6 mt-8 border-t border-white/15 flex items-center justify-between text-xs text-[#FAF8F4]/75">
                <span>{{ $clinicName }}</span>
                <a href="{{ route('public.store.index') }}" class="text-[#FAF8F4] font-semibold hover:underline">
                    Explorar Loja Virtual <i class="fas fa-arrow-right ml-1" aria-hidden="true"></i>
                </a>
            </div>
        </aside>

        {{-- Formulário OTP em 2 etapas --}}
        <div class="p-7 sm:p-10 flex flex-col justify-center">
            <div class="text-center md:text-left mb-6">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="" width="160" height="54" decoding="async" class="mx-auto md:mx-0 mb-3 object-contain" style="max-height: 54px; max-width: 160px;">
                @else
                    <i class="fas fa-paw text-4xl mb-3 text-[#163026]" aria-hidden="true"></i>
                @endif
                <p class="portal-kicker mb-1 justify-center md:justify-start">Área Exclusiva</p>
                <h1 class="portal-page-title">Portal do Tutor</h1>
                <p class="text-sm text-[#5C6760] mt-1">Acesso rápido e seguro pelo seu WhatsApp cadastrado</p>
            </div>

            @if(session('otp_sent'))
                <div class="mb-5 portal-alert portal-alert--success text-sm" role="status">
                    <i class="fab fa-whatsapp text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                    <div>
                        <p class="font-semibold">{{ session('otp_sent') }}</p>
                        @if($maskedPhone)
                            <p class="mt-1 text-xs">
                                Destino informado: <strong>{{ $maskedPhone }}</strong> &middot; Validade: {{ (int) config('portal.otp.ttl_minutes', 5) }} minutos.
                            </p>
                        @endif
                    </div>
                </div>
            @endif

            @if($errors->any())
                <div class="mb-5 portal-alert portal-alert--danger text-sm" role="alert">
                    <i class="fas fa-exclamation-circle text-base mt-0.5 shrink-0" aria-hidden="true"></i>
                    <div class="space-y-1">
                        @foreach($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Etapa 1: Solicitar código OTP --}}
            <div id="otp-request-section" class="{{ $showVerifyFirst ? 'hidden' : '' }}">
                <form method="POST" action="{{ route('portal.login.code') }}" id="otp-request-form" class="space-y-4">
                    @csrf
                    <div>
                        <label class="portal-label" for="phone">WhatsApp cadastrado</label>
                        <input
                            id="phone"
                            type="tel"
                            name="phone"
                            value="{{ $phoneValue }}"
                            required
                            autocomplete="tel"
                            inputmode="tel"
                            class="portal-input"
                            placeholder="(44) 99999-9999"
                        >
                        <p class="mt-1.5 text-xs text-[#5C6760]">Informe DDD + número cadastrado na clínica.</p>
                    </div>

                    <button
                        type="submit"
                        class="portal-btn portal-btn-primary w-full py-3.5 text-base shadow-sm"
                        data-loading-text="Enviando código..."
                    >
                        <i class="fab fa-whatsapp text-lg" aria-hidden="true"></i>
                        <span>Enviar código pelo WhatsApp</span>
                    </button>
                </form>

                <div class="mt-5 pt-4 border-t border-[#E4DCCE] text-center">
                    <button type="button" id="btn-show-verify" class="portal-link text-sm min-h-[44px] px-2">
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
                            <label class="portal-label mb-0" for="verify-phone">WhatsApp cadastrado</label>
                            <button type="button" id="btn-change-phone" class="portal-link text-xs min-h-[44px] inline-flex items-center px-1">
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
                            class="portal-input bg-[#FAF8F4] focus:bg-white"
                            placeholder="(44) 99999-9999"
                        >
                    </div>

                    <div>
                        <label class="portal-label" for="code">Código de 6 dígitos</label>
                        <input
                            id="code"
                            type="text"
                            name="code"
                            required
                            inputmode="numeric"
                            pattern="[0-9]{6}"
                            maxlength="6"
                            autocomplete="one-time-code"
                            class="portal-input otp-code-input"
                            placeholder="000000"
                        >
                    </div>

                    <button
                        type="submit"
                        class="portal-btn portal-btn-primary w-full py-3.5 text-base shadow-sm"
                        data-loading-text="Verificando código..."
                    >
                        <i class="fas fa-sign-in-alt" aria-hidden="true"></i>
                        <span>Entrar no Portal</span>
                    </button>
                </form>

                <div class="mt-4 pt-4 border-t border-[#E4DCCE] flex items-center justify-between text-xs text-[#5C6760]">
                    <span>Não recebeu o código?</span>
                    <form method="POST" action="{{ route('portal.login.code') }}" class="m-0">
                        @csrf
                        <input type="hidden" name="phone" id="resend-phone" value="{{ $phoneValue }}">
                        <button
                            type="submit"
                            id="btn-resend-otp"
                            data-retry-after="{{ $retryAfter }}"
                            class="portal-link disabled:opacity-50 disabled:cursor-not-allowed min-h-[44px] inline-flex items-center px-2"
                        >
                            Reenviar código
                        </button>
                    </form>
                </div>
            </div>

            <div class="mt-6 pt-4 border-t border-[#E4DCCE] flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[#5C6760]">
                <span class="inline-flex items-center gap-1.5">
                    <i class="fas fa-shield-alt text-[#486B58]" aria-hidden="true"></i>
                    Conectado por {{ (int) config('portal.session.ttl_days', 30) }} dias neste dispositivo.
                </span>
                <a href="{{ route('home') }}" class="portal-link md:hidden">Voltar ao site</a>
            </div>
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
