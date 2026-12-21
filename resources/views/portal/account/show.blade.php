@extends('portal.layouts.app', ['title' => 'Minha Conta e Segurança'])

@section('content')
<x-portal.page-header
    kicker="Segurança & Privacidade"
    title="Minha Conta e Segurança"
    subtitle="Gerencie seus dados de contato, endereço, WhatsApp de acesso e dispositivos conectados."
    icon="fa-user-shield"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        <a href="{{ route('portal.preferences.edit') }}" class="portal-btn portal-btn-outline text-sm">
            <i class="fas fa-sliders-h" aria-hidden="true"></i>
            <span>Preferências LGPD</span>
        </a>
    </x-slot:actions>
</x-portal.page-header>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    {{-- Coluna Principal: Dados Pessoais e Endereço --}}
    <div class="lg:col-span-2 space-y-6">
        <section class="portal-card p-6 portal-fade-in" aria-labelledby="sec-dados">
            <h2 id="sec-dados" class="portal-section-title">
                <i class="fas fa-id-card" aria-hidden="true"></i>
                Dados Cadastrais e Endereço
            </h2>

            {{-- Campos protegidos (somente leitura) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6 p-4 bg-[#FAF8F4] rounded-xl border border-[#E4DCCE]">
                <div>
                    <span class="block text-xs font-bold uppercase tracking-wider text-[#5C6760]">Nome Completo</span>
                    <p class="text-base font-bold text-[#163026] mt-1">{{ $tutor->name }}</p>
                </div>
                <div>
                    <span class="block text-xs font-bold uppercase tracking-wider text-[#5C6760]">CPF</span>
                    <p class="text-base font-bold text-[#163026] mt-1 portal-tabular">{{ $tutor->cpf ?: 'Não informado' }}</p>
                </div>
                <div class="sm:col-span-2 text-xs text-[#5C6760] flex items-center gap-2 pt-1 border-t border-[#E4DCCE]">
                    <i class="fas fa-lock text-[#486B58]" aria-hidden="true"></i>
                    <span>Por segurança, nome e CPF só podem ser alterados presencialmente ou pela recepção da clínica.</span>
                </div>
            </div>

            <form method="POST" action="{{ route('portal.account.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="email" class="portal-label">E-mail</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $tutor->email) }}"
                               autocomplete="email"
                               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                               class="portal-input @error('email') border-[#9B2C2C] @enderror" placeholder="seu@email.com">
                        @error('email')<p id="email-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="birth_date" class="portal-label">Data de Nascimento</label>
                        <input id="birth_date" type="date" name="birth_date"
                               autocomplete="bday"
                               value="{{ old('birth_date', $tutor->birth_date ? $tutor->birth_date->format('Y-m-d') : '') }}"
                               @error('birth_date') aria-invalid="true" aria-describedby="birth_date-error" @enderror
                               class="portal-input @error('birth_date') border-[#9B2C2C] @enderror">
                        @error('birth_date')<p id="birth_date-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="profession" class="portal-label">Profissão</label>
                    <input id="profession" type="text" name="profession" value="{{ old('profession', $tutor->profession) }}"
                           autocomplete="organization-title"
                           @error('profession') aria-invalid="true" aria-describedby="profession-error" @enderror
                           class="portal-input @error('profession') border-[#9B2C2C] @enderror" placeholder="Opcional">
                    @error('profession')<p id="profession-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>

                <hr class="border-[#E4DCCE] my-5">
                <h3 class="portal-display text-base font-semibold text-[#163026] flex items-center gap-2">
                    <i class="fas fa-map-marker-alt text-[#486B58]" aria-hidden="true"></i>
                    Endereço Principal (usado em entregas e documentos)
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="zipcode" class="portal-label">CEP</label>
                        <input id="zipcode" type="text" name="zipcode" value="{{ old('zipcode', $tutor->zipcode) }}"
                               autocomplete="postal-code"
                               @error('zipcode') aria-invalid="true" aria-describedby="zipcode-error" @enderror
                               class="portal-input portal-tabular @error('zipcode') border-[#9B2C2C] @enderror" placeholder="00000-000">
                        @error('zipcode')<p id="zipcode-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="address" class="portal-label">Logradouro</label>
                        <input id="address" type="text" name="address" value="{{ old('address', $tutor->address) }}"
                               autocomplete="address-line1"
                               @error('address') aria-invalid="true" aria-describedby="address-error" @enderror
                               class="portal-input @error('address') border-[#9B2C2C] @enderror" placeholder="Rua, Avenida...">
                        @error('address')<p id="address-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="number" class="portal-label">Número</label>
                        <input id="number" type="text" name="number" value="{{ old('number', $tutor->number) }}"
                               @error('number') aria-invalid="true" aria-describedby="number-error" @enderror
                               class="portal-input @error('number') border-[#9B2C2C] @enderror" placeholder="Nº">
                        @error('number')<p id="number-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="complement" class="portal-label">Complemento</label>
                        <input id="complement" type="text" name="complement" value="{{ old('complement', $tutor->complement) }}"
                               autocomplete="address-line2"
                               @error('complement') aria-invalid="true" aria-describedby="complement-error" @enderror
                               class="portal-input @error('complement') border-[#9B2C2C] @enderror" placeholder="Apto, bloco, referência...">
                        @error('complement')<p id="complement-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="neighborhood" class="portal-label">Bairro</label>
                        <input id="neighborhood" type="text" name="neighborhood" value="{{ old('neighborhood', $tutor->neighborhood) }}"
                               autocomplete="address-level3"
                               @error('neighborhood') aria-invalid="true" aria-describedby="neighborhood-error" @enderror
                               class="portal-input @error('neighborhood') border-[#9B2C2C] @enderror">
                        @error('neighborhood')<p id="neighborhood-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="city" class="portal-label">Cidade</label>
                        <input id="city" type="text" name="city" value="{{ old('city', $tutor->city) }}"
                               autocomplete="address-level2"
                               @error('city') aria-invalid="true" aria-describedby="city-error" @enderror
                               class="portal-input @error('city') border-[#9B2C2C] @enderror">
                        @error('city')<p id="city-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="state" class="portal-label">UF</label>
                        <input id="state" type="text" name="state" maxlength="2" value="{{ old('state', $tutor->state) }}"
                               autocomplete="address-level1"
                               @error('state') aria-invalid="true" aria-describedby="state-error" @enderror
                               class="portal-input uppercase @error('state') border-[#9B2C2C] @enderror" placeholder="PR">
                        @error('state')<p id="state-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" class="portal-btn portal-btn-primary" data-loading-text="Salvando...">
                        <i class="fas fa-save" aria-hidden="true"></i>
                        <span>Salvar Dados</span>
                    </button>
                </div>
            </form>
        </section>

        {{-- Sessões Ativas --}}
        <section class="portal-card p-6 portal-fade-in" aria-labelledby="sec-sessoes">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <h2 id="sec-sessoes" class="portal-section-title mb-0">
                    <i class="fas fa-laptop-house" aria-hidden="true"></i>
                    Dispositivos e Sessões Ativas ({{ $activeSessions->count() }})
                </h2>
                @if($activeSessions->count() > 1)
                    <form method="POST" action="{{ route('portal.account.sessions.revoke-others') }}"
                          onsubmit="return confirm('Encerrar todas as outras sessões ativas em outros dispositivos?');">
                        @csrf
                        <button type="submit" class="portal-btn portal-btn-secondary text-xs">
                            <i class="fas fa-shield-alt" aria-hidden="true"></i>
                            <span>Encerrar outras sessões</span>
                        </button>
                    </form>
                @endif
            </div>

            <p class="text-sm text-[#5C6760] mb-4">
                Cada sessão permanece conectada por até 30 dias absolutos. Caso não reconheça algum acesso, encerre-o imediatamente.
            </p>

            @if($activeSessions->isEmpty())
                <div class="p-4 bg-[#FAF8F4] border border-[#E4DCCE] rounded-xl text-sm text-[#5C6760]">
                    Nenhuma sessão persistente registrada no momento.
                </div>
            @else
                <div class="space-y-3">
                    @foreach($activeSessions as $sess)
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl border {{ $sess['is_current'] ? 'border-[#C7DDD0] bg-[#E8EFEA]/60' : 'border-[#E4DCCE] bg-[#FAF8F4]' }}">
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold text-[#163026]">{{ $sess['device_label'] }}</span>
                                    @if($sess['is_current'])
                                        <x-portal.status-badge tone="success">Este dispositivo</x-portal.status-badge>
                                    @endif
                                </div>
                                <p class="text-xs text-[#5C6760] mt-1 portal-tabular">
                                    IP: {{ $sess['ip_address'] }} ·
                                    Último uso: {{ $sess['last_used_at'] ? $sess['last_used_at']->format('d/m/Y H:i') : '-' }} ·
                                    Expira em: {{ $sess['expires_at'] ? $sess['expires_at']->format('d/m/Y') : '-' }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('portal.account.sessions.revoke', $sess['id']) }}"
                                  onsubmit="return confirm('{{ $sess['is_current'] ? 'Encerrar a sessão atual fará logout deste dispositivo. Continuar?' : 'Encerrar esta sessão?' }}');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="portal-btn text-xs px-3.5 min-h-[44px] bg-[#FBEAEA] text-[#9B2C2C] border border-[#F3CACA] hover:bg-[#9B2C2C] hover:text-white">
                                    <i class="fas fa-times-circle" aria-hidden="true"></i>
                                    <span>{{ $sess['is_current'] ? 'Sair deste' : 'Encerrar' }}</span>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    {{-- Coluna Lateral: Alteração Segura de WhatsApp --}}
    <div class="space-y-6">
        <section class="portal-card p-6 portal-fade-in" aria-labelledby="sec-whatsapp">
            <h2 id="sec-whatsapp" class="portal-section-title">
                <i class="fab fa-whatsapp" aria-hidden="true"></i>
                WhatsApp de Acesso
            </h2>
            <p class="text-sm text-[#5C6760] mb-3">
                Número atual: <strong class="text-[#163026] portal-tabular">{{ $maskedPhone }}</strong>
            </p>
            <div class="p-3.5 bg-[#E8F1F5] border border-[#C8DDE8] rounded-xl text-xs text-[#1F546B] mb-4 leading-relaxed">
                <i class="fas fa-info-circle mr-1" aria-hidden="true"></i>
                Para alterar seu WhatsApp, enviaremos um código de 6 dígitos para o <strong>novo número</strong>. Ao confirmar, todas as sessões antigas serão encerradas automaticamente por segurança.
            </div>

            <form method="POST" action="{{ route('portal.account.phone.request') }}" class="space-y-3 mb-5">
                @csrf
                <div>
                    <label for="new_phone" class="portal-label">Novo WhatsApp (com DDD)</label>
                    <input id="new_phone" type="tel" name="new_phone"
                           autocomplete="tel"
                           value="{{ old('new_phone', $pendingNewPhone) }}"
                           @error('new_phone') aria-invalid="true" aria-describedby="new_phone-error" @enderror
                           class="portal-input @error('new_phone') border-[#9B2C2C] @enderror" placeholder="(44) 99999-9999" required>
                    @error('new_phone')<p id="new_phone-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="portal-btn portal-btn-primary w-full text-sm" data-loading-text="Enviando código...">
                    <i class="fab fa-whatsapp" aria-hidden="true"></i>
                    <span>Enviar Código para Novo Número</span>
                </button>
            </form>

            @if($pendingNewPhone)
                <hr class="border-[#E4DCCE] my-4">
                <form method="POST" action="{{ route('portal.account.phone.confirm') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="new_phone" value="{{ $pendingNewPhone }}">
                    <p class="text-xs text-[#5C6760]">
                        Código enviado para <strong class="text-[#163026]">{{ $pendingMaskedPhone ?: $pendingNewPhone }}</strong>:
                    </p>
                    <div>
                        <label for="otp_code" class="portal-label">Código de 6 dígitos</label>
                        <input id="otp_code" type="text" name="code" inputmode="numeric" maxlength="6"
                               @error('code') aria-invalid="true" aria-describedby="otp_code-error" @enderror
                               class="portal-input text-center tracking-widest text-lg font-bold portal-tabular @error('code') border-[#9B2C2C] @enderror"
                               placeholder="000000" required autocomplete="one-time-code">
                        @error('code')<p id="otp_code-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="portal-btn portal-btn-accent w-full text-sm" data-loading-text="Confirmando...">
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        <span>Confirmar Alteração</span>
                    </button>
                </form>
            @endif
        </section>

        <section class="portal-card p-6 portal-fade-in" aria-labelledby="sec-atalhos">
            <h2 id="sec-atalhos" class="portal-section-title">
                <i class="fas fa-life-ring" aria-hidden="true"></i>
                Atalhos Úteis
            </h2>
            <div class="space-y-2 text-sm">
                <a href="{{ route('portal.documents.index') }}" class="portal-card-muted flex items-center justify-between p-3.5 text-[#163026] font-semibold">
                    <span><i class="fas fa-folder-open mr-2 text-[#486B58]" aria-hidden="true"></i>Documentos e Certificados</span>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </a>
                <a href="{{ route('portal.invoices.index') }}" class="portal-card-muted flex items-center justify-between p-3.5 text-[#163026] font-semibold">
                    <span><i class="fas fa-file-invoice-dollar mr-2 text-[#486B58]" aria-hidden="true"></i>Minhas Faturas</span>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </a>
                <a href="{{ route('portal.preferences.edit') }}" class="portal-card-muted flex items-center justify-between p-3.5 text-[#163026] font-semibold">
                    <span><i class="fas fa-bell-slash mr-2 text-[#486B58]" aria-hidden="true"></i>Preferências de Comunicação</span>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </a>
                <a href="{{ route('portal.docs.index') }}" class="portal-card-muted flex items-center justify-between p-3.5 text-[#163026] font-semibold">
                    <span><i class="fas fa-book-open mr-2 text-[#486B58]" aria-hidden="true"></i>Manual do Tutor</span>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </a>
            </div>
        </section>
    </div>
</div>
@endsection
