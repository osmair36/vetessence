@extends('layouts.public', ['title' => 'Contato & Unidades'])

@section('content')
<section class="ab-page-hero" aria-labelledby="contact-page-heading">
    <div class="ab-v2-container">
        <span class="ab-eyebrow">Contato &amp; Unidades</span>
        <h1 id="contact-page-heading">Estamos prontos para receber você e seu pet</h1>
        <p>
            Confira nossos canais oficiais de atendimento, endereços, horários de funcionamento e acesso direto ao agendamento real pelo Portal do Tutor.
        </p>
    </div>
</section>

<section class="ab-section-v2" aria-label="Canais de atendimento e unidades">
    <div class="ab-v2-container">
        <div class="ab-contact-grid-v2">
            <div style="display: grid; gap: 16px; align-content: start;">
                @forelse($branches as $branch)
                    <article class="ab-card ab-card-pad">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px; flex-wrap: wrap;">
                            <h2 class="font-display" style="margin: 0; font-size: 20px; color: var(--ab-v2-green-dark);">{{ $branch->name }}</h2>
                            @if($branch->is_main)
                                <span class="ab-badge ab-badge-success">Unidade Principal</span>
                            @endif
                        </div>

                        @php
                            $addrParts = array_filter([
                                trim(implode(', ', array_filter([$branch->address, $branch->number]))),
                                $branch->neighborhood,
                                trim(implode(' - ', array_filter([$branch->city, $branch->state]))),
                            ]);
                        @endphp

                        @if(!empty($addrParts))
                            <p style="margin: 0 0 8px; font-size: 14.5px; color: var(--ab-ink-600);">
                                <strong>Endereço:</strong> {{ implode(' · ', $addrParts) }}
                            </p>
                        @endif

                        <p style="margin: 0 0 12px; font-size: 14px; color: var(--ab-ink-600);">
                            <strong>Horário de atendimento:</strong> {{ $storeConfig['business_hours_start'] ?? '08:00' }} às {{ $storeConfig['business_hours_end'] ?? '18:00' }}
                        </p>

                        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                            @if($branch->phone)
                                <a href="tel:{{ preg_replace('/\D+/', '', $branch->phone) }}" class="ab-btn ab-btn-primary ab-btn-sm">
                                    Ligar / WhatsApp: {{ $branch->phone }}
                                </a>
                            @endif
                            @if($branch->email)
                                <a href="mailto:{{ $branch->email }}" class="ab-btn ab-btn-secondary ab-btn-sm">
                                    {{ $branch->email }}
                                </a>
                            @endif
                        </div>
                    </article>
                @empty
                    <article class="ab-card ab-card-pad">
                        <h2 class="font-display" style="margin: 0 0 8px; font-size: 20px; color: var(--ab-v2-green-dark);">{{ branding('clinic_name', 'Amigo Bicho') }}</h2>
                        <p style="margin: 0; font-size: 14.5px; color: var(--ab-ink-600);">
                            Atendimento clínico, vacinação, exames e pet shop integrado ao Portal do Tutor.
                        </p>
                    </article>
                @endforelse
            </div>

            <div class="ab-card ab-card-pad contact-panel-card" style="background: var(--ab-sand-100); align-content: start;">
                <div>
                    <span class="ab-eyebrow" style="margin-bottom: 8px;">Tutores já cadastrados</span>
                    <h2 class="font-display">Agendamento em tempo real no Portal</h2>
                    <p style="margin: 0; font-size: 14.5px; color: var(--ab-ink-600); line-height: 1.6;">
                        Para garantir disponibilidade real de veterinários e evitar conflito de horários, os agendamentos de consultas e retornos são realizados diretamente no Portal do Tutor com autenticação por código OTP no WhatsApp.
                    </p>
                    <div class="contact-panel-actions">
                        <a href="{{ route('portal.appointments.create') }}" class="ab-btn ab-btn-primary">Agendar Consulta pelo Portal</a>
                        <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-secondary">Ver Serviços Online</a>
                    </div>
                </div>

                <div style="padding-top: 18px; border-top: 1px solid var(--ab-sand-200);">
                    <span class="ab-eyebrow" style="margin-bottom: 8px;">Primeiro atendimento</span>
                    <h2 class="font-display">Primeira visita ou dúvidas?</h2>
                    <p style="margin: 0; font-size: 14.5px; color: var(--ab-ink-600); line-height: 1.6;">
                        Se ainda não possui cadastro conosco, fale com nossa recepção pelo telefone ou WhatsApp oficial da unidade
                        @if($mainBranch?->phone)
                            (<strong>{{ $mainBranch->phone }}</strong>)
                        @endif
                        para cadastrar seu pet e liberar seu acesso imediato ao Portal do Tutor.
                    </p>
                </div>

                <div style="padding-top: 18px; border-top: 1px solid var(--ab-sand-200);">
                    <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: var(--ab-v2-green-dark);">Recebeu um link pelo WhatsApp?</h3>
                    <p style="margin: 0 0 12px; font-size: 14px; color: var(--ab-ink-600);">
                        Você também pode identificar seu cadastro para acompanhar pedidos online e agendamentos.
                    </p>
                    <a href="{{ route('online-store.identify') }}" class="ab-btn ab-btn-outline ab-btn-sm">Acesso via Link WhatsApp</a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
