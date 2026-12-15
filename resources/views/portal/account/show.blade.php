@extends('portal.layouts.app', ['title' => 'Minha Conta e Segurança'])

@section('content')
<div class="mb-6 portal-fade-in">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-3">
                <i class="fas fa-user-shield" style="color: var(--brand-primary, #455e36)"></i>
                Minha Conta e Segurança
            </h1>
            <p class="text-gray-500 mt-1">Gerencie seus dados de contato, endereço, WhatsApp de acesso e dispositivos conectados.</p>
        </div>
        <a href="{{ route('portal.preferences.edit') }}"
           class="portal-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-sliders-h"></i>
            Preferências LGPD
        </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    {{-- Coluna Principal: Dados Pessoais e Endereço --}}
    <div class="lg:col-span-2 space-y-6">
        <div class="portal-card p-6 portal-fade-in">
            <h2 class="portal-section-title">
                <i class="fas fa-id-card"></i>
                Dados Cadastrais e Endereço
            </h2>

            {{-- Campos protegidos (somente leitura) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6 p-4 bg-gray-50 rounded-xl border border-gray-200">
                <div>
                    <span class="block text-xs font-semibold uppercase tracking-wide text-gray-500">Nome Completo</span>
                    <p class="text-base font-semibold text-gray-800 mt-1">{{ $tutor->name }}</p>
                </div>
                <div>
                    <span class="block text-xs font-semibold uppercase tracking-wide text-gray-500">CPF</span>
                    <p class="text-base font-semibold text-gray-800 mt-1">{{ $tutor->cpf ?: 'Não informado' }}</p>
                </div>
                <div class="sm:col-span-2 text-xs text-gray-500 flex items-center gap-2">
                    <i class="fas fa-lock text-gray-400"></i>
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
                               class="portal-input" placeholder="seu@email.com">
                    </div>
                    <div>
                        <label for="birth_date" class="portal-label">Data de Nascimento</label>
                        <input id="birth_date" type="date" name="birth_date"
                               value="{{ old('birth_date', $tutor->birth_date ? $tutor->birth_date->format('Y-m-d') : '') }}"
                               class="portal-input">
                    </div>
                </div>

                <div>
                    <label for="profession" class="portal-label">Profissão</label>
                    <input id="profession" type="text" name="profession" value="{{ old('profession', $tutor->profession) }}"
                           class="portal-input" placeholder="Opcional">
                </div>

                <hr class="border-gray-200 my-4">
                <h3 class="text-base font-bold text-gray-700 flex items-center gap-2">
                    <i class="fas fa-map-marker-alt text-gray-500"></i>
                    Endereço Principal (usado em entregas e documentos)
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="zipcode" class="portal-label">CEP</label>
                        <input id="zipcode" type="text" name="zipcode" value="{{ old('zipcode', $tutor->zipcode) }}"
                               class="portal-input" placeholder="00000-000">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="address" class="portal-label">Logradouro</label>
                        <input id="address" type="text" name="address" value="{{ old('address', $tutor->address) }}"
                               class="portal-input" placeholder="Rua, Avenida...">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="number" class="portal-label">Número</label>
                        <input id="number" type="text" name="number" value="{{ old('number', $tutor->number) }}"
                               class="portal-input" placeholder="Nº">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="complement" class="portal-label">Complemento</label>
                        <input id="complement" type="text" name="complement" value="{{ old('complement', $tutor->complement) }}"
                               class="portal-input" placeholder="Apto, bloco, referência...">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="neighborhood" class="portal-label">Bairro</label>
                        <input id="neighborhood" type="text" name="neighborhood" value="{{ old('neighborhood', $tutor->neighborhood) }}"
                               class="portal-input">
                    </div>
                    <div>
                        <label for="city" class="portal-label">Cidade</label>
                        <input id="city" type="text" name="city" value="{{ old('city', $tutor->city) }}"
                               class="portal-input">
                    </div>
                    <div>
                        <label for="state" class="portal-label">UF</label>
                        <input id="state" type="text" name="state" maxlength="2" value="{{ old('state', $tutor->state) }}"
                               class="portal-input uppercase" placeholder="PR">
                    </div>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" class="portal-btn text-white" style="background-color: var(--brand-primary, #455e36)" data-loading-text="Salvando...">
                        <i class="fas fa-save"></i>
                        Salvar Dados
                    </button>
                </div>
            </form>
        </div>

        {{-- Sessões Ativas --}}
        <div class="portal-card p-6 portal-fade-in">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <h2 class="portal-section-title mb-0">
                    <i class="fas fa-laptop-house"></i>
                    Dispositivos e Sessões Ativas ({{ $activeSessions->count() }})
                </h2>
                @if($activeSessions->count() > 1)
                    <form method="POST" action="{{ route('portal.account.sessions.revoke-others') }}"
                          onsubmit="return confirm('Encerrar todas as outras sessões ativas em outros dispositivos?');">
                        @csrf
                        <button type="submit" class="portal-btn bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 text-sm">
                            <i class="fas fa-shield-alt"></i>
                            Encerrar outras sessões
                        </button>
                    </form>
                @endif
            </div>

            <p class="text-sm text-gray-500 mb-4">
                Cada sessão permanece conectada por até 30 dias absolutos. Caso não reconheça algum acesso, encerre-o imediatamente.
            </p>

            @if($activeSessions->isEmpty())
                <div class="p-4 bg-gray-50 rounded-xl text-sm text-gray-500">
                    Nenhuma sessão persistente registrada no momento.
                </div>
            @else
                <div class="space-y-3">
                    @foreach($activeSessions as $sess)
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl border {{ $sess['is_current'] ? 'border-green-300 bg-green-50/50' : 'border-gray-200 bg-gray-50' }}">
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-semibold text-gray-800">{{ $sess['device_label'] }}</span>
                                    @if($sess['is_current'])
                                        <span class="portal-badge bg-green-100 text-green-800">Este dispositivo</span>
                                    @endif
                                </div>
                                <p class="text-xs text-gray-500 mt-1">
                                    IP: {{ $sess['ip_address'] }} ·
                                    Último uso: {{ $sess['last_used_at'] ? $sess['last_used_at']->format('d/m/Y H:i') : '-' }} ·
                                    Expira em: {{ $sess['expires_at'] ? $sess['expires_at']->format('d/m/Y') : '-' }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('portal.account.sessions.revoke', $sess['id']) }}"
                                  onsubmit="return confirm('{{ $sess['is_current'] ? 'Encerrar a sessão atual fará logout deste dispositivo. Continuar?' : 'Encerrar esta sessão?' }}');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-2 rounded-lg text-sm font-medium text-red-700 bg-red-50 hover:bg-red-100 transition">
                                    <i class="fas fa-times-circle mr-1"></i>
                                    {{ $sess['is_current'] ? 'Sair deste' : 'Encerrar' }}
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Coluna Lateral: Alteração Segura de WhatsApp --}}
    <div class="space-y-6">
        <div class="portal-card p-6 portal-fade-in">
            <h2 class="portal-section-title">
                <i class="fab fa-whatsapp text-green-600"></i>
                WhatsApp de Acesso
            </h2>
            <p class="text-sm text-gray-600 mb-3">
                Número atual: <strong class="text-gray-900">{{ $maskedPhone }}</strong>
            </p>
            <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 mb-4">
                <i class="fas fa-info-circle mr-1"></i>
                Para alterar seu WhatsApp, enviaremos um código de 6 dígitos para o <strong>novo número</strong>. Ao confirmar, todas as sessões antigas serão encerradas automaticamente por segurança.
            </div>

            <form method="POST" action="{{ route('portal.account.phone.request') }}" class="space-y-3 mb-5">
                @csrf
                <div>
                    <label for="new_phone" class="portal-label text-sm">Novo WhatsApp (com DDD)</label>
                    <input id="new_phone" type="tel" name="new_phone"
                           value="{{ old('new_phone', $pendingNewPhone) }}"
                           class="portal-input" placeholder="(44) 99999-9999" required>
                </div>
                <button type="submit" class="portal-btn w-full bg-green-600 hover:bg-green-700 text-white" data-loading-text="Enviando código...">
                    <i class="fab fa-whatsapp"></i>
                    Enviar Código para Novo Número
                </button>
            </form>

            @if($pendingNewPhone)
                <hr class="border-gray-200 my-4">
                <form method="POST" action="{{ route('portal.account.phone.confirm') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="new_phone" value="{{ $pendingNewPhone }}">
                    <p class="text-xs text-gray-600">
                        Código enviado para <strong>{{ $pendingMaskedPhone ?: $pendingNewPhone }}</strong>:
                    </p>
                    <div>
                        <label for="otp_code" class="portal-label text-sm">Código de 6 dígitos</label>
                        <input id="otp_code" type="text" name="code" inputmode="numeric" maxlength="6"
                               class="portal-input text-center tracking-widest text-lg font-bold"
                               placeholder="000000" required autocomplete="one-time-code">
                    </div>
                    <button type="submit" class="portal-btn w-full text-white" style="background-color: var(--brand-primary, #455e36)" data-loading-text="Confirmando...">
                        <i class="fas fa-check-circle"></i>
                        Confirmar Alteração
                    </button>
                </form>
            @endif
        </div>

        <div class="portal-card p-6 portal-fade-in">
            <h2 class="portal-section-title">
                <i class="fas fa-life-ring"></i>
                Atalhos Úteis
            </h2>
            <div class="space-y-2 text-sm">
                <a href="{{ route('portal.documents.index') }}" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 transition">
                    <span><i class="fas fa-folder-open mr-2 text-gray-500"></i>Documentos e Certificados</span>
                    <i class="fas fa-chevron-right text-gray-400"></i>
                </a>
                <a href="{{ route('portal.invoices.index') }}" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 transition">
                    <span><i class="fas fa-file-invoice-dollar mr-2 text-gray-500"></i>Minhas Faturas</span>
                    <i class="fas fa-chevron-right text-gray-400"></i>
                </a>
                <a href="{{ route('portal.preferences.edit') }}" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 transition">
                    <span><i class="fas fa-bell-slash mr-2 text-gray-500"></i>Preferências de Comunicação</span>
                    <i class="fas fa-chevron-right text-gray-400"></i>
                </a>
                <a href="{{ route('portal.docs.index') }}" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 hover:bg-gray-100 text-gray-700 transition">
                    <span><i class="fas fa-book-open mr-2 text-gray-500"></i>Manual do Tutor</span>
                    <i class="fas fa-chevron-right text-gray-400"></i>
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
