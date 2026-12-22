@extends('layouts.public', ['title' => 'Serviços Clínicos & Pet Shop'])

@section('content')
<section class="ab-page-hero" aria-labelledby="services-page-heading">
    <div class="ab-v2-container">
        <span class="ab-eyebrow">Serviços Especializados</span>
        <h1 id="services-page-heading">Cuidado completo para cada fase da vida do seu pet</h1>
        <p>
            Da medicina preventiva ao spa botânico, cada atendimento segue protocolos clínicos rigorosos e fica registrado automaticamente no Portal do Tutor — com histórico, carteira de vacinação, exames em PDF e agendamento online integrado.
        </p>
    </div>
</section>

<section class="ab-section-v2" aria-label="Pilares de atendimento">
    <div class="ab-v2-container">
        <div class="ab-services-grid-v2">
            <article class="ab-service-card-v2">
                <span class="ab-service-icon-v2" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"/><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"/><circle cx="20" cy="10" r="2"/></svg>
                </span>
                <h2>Clínica Geral &amp; Preventiva</h2>
                <p>Consultas veterinárias com escuta atenta, exame físico detalhado, diagnóstico preciso e prontuário compartilhável no Portal do Tutor.</p>
                <a href="{{ route('portal.appointments.create') }}" class="ab-btn ab-btn-primary ab-btn-sm">Agendar consulta &rarr;</a>
            </article>

            <article class="ab-service-card-v2">
                <span class="ab-service-icon-v2" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
                </span>
                <h2>Vacinação &amp; Imunização</h2>
                <p>Protocolos vacinais éticos com rastreabilidade de lote, carteira digital atualizada e lembretes automáticos via WhatsApp.</p>
                <a href="{{ route('portal.vaccinations.index') }}" class="ab-btn ab-btn-secondary ab-btn-sm">Ver carteira no Portal &rarr;</a>
            </article>

            <article class="ab-service-card-v2">
                <span class="ab-service-icon-v2" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                </span>
                <h2>Exames &amp; Laudos em PDF</h2>
                <p>Exames laboratoriais e de imagem com acesso seguro aos laudos em PDF assim que liberados pelo médico veterinário responsável.</p>
                <a href="{{ route('portal.exams.index') }}" class="ab-btn ab-btn-secondary ab-btn-sm">Consultar exames &rarr;</a>
            </article>

            <article class="ab-service-card-v2">
                <span class="ab-service-icon-v2" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                </span>
                <h2>Banho &amp; Tosa Botânico</h2>
                <p>Higienização hipoalergênica em ambiente climatizado com baixa sobrecarga sonora, acompanhamento veterinário e reserva de horário online.</p>
                <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-secondary ab-btn-sm">Reservar horário &rarr;</a>
            </article>
        </div>

        @if($availableServices->isNotEmpty())
            <div style="margin-top: 36px;">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:18px;">
                    <div>
                        <span class="ab-eyebrow">Disponíveis para Reserva Online</span>
                        <h2 class="font-display" style="margin:6px 0 0;font-size:clamp(1.4rem,2.4vw,1.9rem);color:var(--ab-v2-green-dark);">Serviços com agendamento integrado</h2>
                    </div>
                    <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-outline ab-btn-sm">Ver todos na Loja &rarr;</a>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;">
                    @foreach($availableServices as $svc)
                        <article class="ab-card ab-card-pad" style="display:flex;flex-direction:column;gap:10px;">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                <div>
                                    <span style="font-size:11.5px;text-transform:uppercase;letter-spacing:0.06em;font-weight:700;color:var(--ab-sage-500);">{{ $svc['category_name'] ?? 'Serviço' }}</span>
                                    <h3 class="font-display" style="margin:3px 0 0;font-size:18px;color:var(--ab-v2-green-dark);">{{ $svc['name'] }}</h3>
                                </div>
                                @if(!empty($svc['duration']))
                                    <span class="ab-badge ab-badge-sand">{{ (int) $svc['duration'] }} min</span>
                                @endif
                            </div>
                            @if(!empty($svc['description']))
                                <p style="margin:0;font-size:13.5px;color:var(--ab-ink-600);flex:1;">{{ \Illuminate\Support\Str::limit($svc['description'], 120) }}</p>
                            @endif
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding-top:12px;border-top:1px solid var(--ab-sand-100);margin-top:auto;">
                                <span class="font-display tabular" style="font-size:20px;color:var(--ab-v2-green-dark);">
                                    R$ {{ number_format((float) ($svc['price'] ?? 0), 2, ',', '.') }}
                                </span>
                                <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-primary ab-btn-sm">Agendar</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif

        @if($featuredProducts->isNotEmpty())
            <div style="margin-top: 44px; padding: 28px; border-radius: 24px; background: linear-gradient(135deg, #1E6324 0%, #144719 100%); color: #FAF8F4;">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:18px;">
                    <div style="max-width: 60ch;">
                        <span style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--ab-v2-gold-light);">
                            Loja Virtual Integrada
                        </span>
                        <h2 class="font-display" style="margin:8px 0 6px;font-size:clamp(1.4rem,2.4vw,1.9rem);color:#FFFFFF;">
                            Nutrição, cuidados e produtos com estoque real
                        </h2>
                        <p style="margin:0;font-size:14.5px;color:rgba(250,248,244,0.88);">
                            Retirada grátis na clínica ou entrega local com pagamento PIX validado no servidor.
                        </p>
                    </div>
                    <a href="{{ route('public.store.index') }}" class="ab-v2-cta ab-v2-cta-gold">Explorar Loja Virtual &rsaquo;</a>
                </div>
            </div>
        @endif
    </div>
</section>
@endsection
