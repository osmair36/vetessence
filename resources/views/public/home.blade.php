@extends('layouts.public', ['title' => 'Início'])

@push('styles')
<link rel="preload" as="image" type="image/webp" href="{{ asset('img/editorial/hero-clinic.webp') }}" imagesrcset="{{ asset('img/editorial/hero-clinic-768.webp') }} 768w, {{ asset('img/editorial/hero-clinic.webp') }} 1344w" imagesizes="(max-width: 959px) 100vw, 50vw" fetchpriority="high">
<style>
    .hero { padding: 28px 0 56px; }
    @media (min-width: 960px) { .hero { padding: 48px 0 80px; } }
    .hero-grid { display: grid; grid-template-columns: 1fr; gap: 32px; align-items: center; }
    .hero-grid > *, .split-grid > *, .contact-grid > *, .services-grid > *, .branches-stack > * { min-width: 0; }
    @media (min-width: 960px) { .hero-grid { grid-template-columns: 1.05fr 1fr; gap: 56px; } }
    .hero-title {
        font-family: var(--ab-font-display);
        font-size: clamp(1.85rem, 4.5vw, 3.35rem);
        line-height: 1.1;
        color: var(--ab-forest-900);
        margin: 16px 0 18px;
        font-weight: 500;
        overflow-wrap: anywhere;
    }
    .hero-title em { font-style: italic; color: var(--ab-forest-700); }
    .hero-lead { font-size: 16px; line-height: 1.65; color: var(--ab-ink-500); max-width: 52ch; margin: 0 0 28px; }
    .hero-cta-row { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 32px; }
    .hero-metrics { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; padding-top: 24px; border-top: 1px solid var(--ab-sand-200); }
    @media (max-width: 380px) { .hero-metrics { grid-template-columns: 1fr; gap: 10px; } }
    .hero-metric-val { font-family: var(--ab-font-display); font-size: 26px; color: var(--ab-forest-900); line-height: 1.1; }
    .hero-metric-lbl { font-size: 12.5px; color: var(--ab-ink-500); margin-top: 4px; }
    .hero-media-wrap { position: relative; }
    .hero-photo { border-radius: var(--ab-radius-xl); overflow: hidden; border: 1px solid var(--ab-sand-200); box-shadow: var(--ab-shadow-lg); aspect-ratio: 16 / 11; background: var(--ab-sand-100); }
    .hero-photo img { width: 100%; height: 100%; object-fit: cover; }
    .hero-float-card {
        position: relative; margin: -28px 16px 0;
        background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(10px);
        border: 1px solid var(--ab-sand-200); border-radius: var(--ab-radius-md);
        padding: 14px 18px; box-shadow: var(--ab-shadow-md);
        display: flex; align-items: center; justify-content: space-between; gap: 14px;
    }
    @media (min-width: 768px) {
        .hero-float-card { position: absolute; left: -24px; bottom: 24px; margin: 0; max-width: 340px; }
    }
    .section { padding: 56px 0; }
    @media (min-width: 960px) { .section { padding: 80px 0; } }
    .section-sand { background: var(--ab-sand-100); border-top: 1px solid var(--ab-sand-200); border-bottom: 1px solid var(--ab-sand-200); }
    .section-head { display: flex; flex-direction: column; gap: 10px; margin-bottom: 36px; max-width: 660px; }
    .section-title { font-family: var(--ab-font-display); font-size: clamp(1.65rem, 3vw, 2.35rem); line-height: 1.18; color: var(--ab-forest-900); margin: 0; }
    .section-sub { color: var(--ab-ink-500); font-size: 15.5px; margin: 0; }
    .services-grid { display: grid; grid-template-columns: 1fr; gap: 20px; }
    @media (min-width: 640px) { .services-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 1024px) { .services-grid { grid-template-columns: repeat(4, 1fr); } }
    .service-icon { width: 48px; height: 48px; border-radius: 14px; background: var(--ab-sage-100); color: var(--ab-forest-700); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 16px; }
    .split-grid { display: grid; grid-template-columns: 1fr; gap: 32px; align-items: center; }
    @media (min-width: 960px) { .split-grid { grid-template-columns: 1fr 1.1fr; gap: 56px; } }
    .media-card { border-radius: var(--ab-radius-xl); overflow: hidden; border: 1px solid var(--ab-sand-200); box-shadow: var(--ab-shadow-md); aspect-ratio: 4 / 3; }
    .media-card img { width: 100%; height: 100%; object-fit: cover; }
    .vet-list { display: grid; gap: 12px; margin-top: 22px; }
    .vet-card { display: flex; align-items: center; gap: 14px; padding: 14px 18px; background: var(--ab-white); border: 1px solid var(--ab-sand-200); border-radius: var(--ab-radius-md); }
    .vet-avatar { width: 48px; height: 48px; border-radius: 50%; background: var(--ab-forest-700); color: var(--ab-cream-50); font-family: var(--ab-font-display); font-size: 17px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .eco-banner {
        background: linear-gradient(135deg, var(--ab-forest-900) 0%, var(--ab-forest-700) 100%);
        color: var(--ab-cream-50); border-radius: var(--ab-radius-xl); padding: 32px 24px;
        display: grid; grid-template-columns: 1fr; gap: 28px; align-items: center; box-shadow: var(--ab-shadow-lg);
    }
    @media (min-width: 960px) { .eco-banner { grid-template-columns: 1.25fr 0.95fr; padding: 48px 52px; } }
    .eco-features { display: grid; gap: 10px; margin: 18px 0 26px; }
    .eco-feature-item { display: flex; align-items: center; gap: 10px; font-size: 14.5px; color: rgba(250, 248, 244, 0.92); }
    .eco-pill-check { width: 24px; height: 24px; border-radius: 50%; background: rgba(212, 162, 83, 0.22); color: var(--ab-amber-400); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .contact-grid { display: grid; grid-template-columns: 1fr; gap: 24px; align-items: start; }
    @media (min-width: 960px) { .contact-grid { grid-template-columns: 1.05fr 1fr; gap: 32px; } }
    .branches-stack { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
    .contact-panel-card { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
    .contact-channel-box {
        padding: 18px 20px; border-radius: var(--ab-radius-md);
        border: 1px solid var(--ab-sand-200); background: var(--ab-cream-50);
        min-width: 0; max-width: 100%; overflow-wrap: anywhere;
    }
    .contact-channel-box .ab-btn { max-width: 100%; white-space: normal; text-align: center; }
    .info-row { display: flex; align-items: flex-start; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--ab-sand-100); }
    .info-row:last-child { border-bottom: none; padding-bottom: 0; }
    .info-row-icon {
        width: 38px; height: 38px; border-radius: 10px;
        background: var(--ab-sage-100); color: var(--ab-forest-700);
        display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
</style>
@endpush

@section('content')
    <section class="hero">
        <div class="ab-container hero-grid">
            <div>
                <span class="ab-eyebrow">Medicina Veterinária com Acolhimento</span>
                <h1 class="hero-title">
                    Cuidado clínico de excelência para quem faz parte da <em>sua família</em>.
                </h1>
                <p class="hero-lead">
                    Consultas veterinárias, vacinação com controle automático de doses, exames laboratoriais com laudo digital em PDF e spa botânico — tudo conectado ao seu Portal do Tutor via WhatsApp.
                </p>
                <div class="hero-cta-row">
                    <a href="{{ route('portal.appointments.create') }}" class="ab-btn ab-btn-primary ab-btn-lg">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        Agendar Consulta
                    </a>
                    <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-secondary ab-btn-lg">
                        Explorar Loja Virtual
                    </a>
                </div>

                <div class="hero-metrics">
                    <div>
                        <div class="hero-metric-val tabular">100%</div>
                        <div class="hero-metric-lbl">Prontuário digital e exames em PDF</div>
                    </div>
                    <div>
                        <div class="hero-metric-val tabular">OTP</div>
                        <div class="hero-metric-lbl">Acesso seguro sem senha pelo WhatsApp</div>
                    </div>
                    <div>
                        <div class="hero-metric-val tabular">PIX</div>
                        <div class="hero-metric-lbl">Produtos e banho com reserva imediata</div>
                    </div>
                </div>
            </div>

            <div class="hero-media-wrap">
                <div class="hero-photo">
                    <picture>
                        <source srcset="{{ asset('img/editorial/hero-clinic-768.webp') }} 768w, {{ asset('img/editorial/hero-clinic.webp') }} 1344w" sizes="(max-width: 959px) 100vw, 50vw" type="image/webp">
                        <img src="{{ asset('img/editorial/hero-clinic.jpg') }}" alt="Atendimento veterinário acolhedor no {{ branding('clinic_name', 'Amigo Bicho') }}" width="1344" height="756" fetchpriority="high" decoding="async">
                    </picture>
                </div>
                <div class="hero-float-card">
                    <div>
                        <span class="ab-badge ab-badge-success ab-badge-dot">Atendimento Integrado</span>
                        <div style="font-weight: 600; color: var(--ab-forest-900); margin-top: 6px; font-size: 14px;">Portal do Tutor &amp; Agenda Online</div>
                        <div style="font-size: 12.5px; color: var(--ab-ink-500);">
                            {{ ($storeConfig['business_hours_start'] ?? '08:00') }} às {{ ($storeConfig['business_hours_end'] ?? '18:00') }}
                        </div>
                    </div>
                    <a href="{{ $tutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-btn ab-btn-primary ab-btn-sm">Portal</a>
                </div>
            </div>
        </div>
    </section>

    <section id="servicos" class="section section-sand">
        <div class="ab-container">
            <div class="section-head">
                <span class="ab-eyebrow">Serviços Especializados</span>
                <h2 class="section-title">Atenção completa em cada fase da vida do seu pet</h2>
                <p class="section-sub">Protocolos clínicos rigorosos combinados a um ambiente tranquilo, pensado para reduzir o estresse de cães e gatos.</p>
            </div>

            <div class="services-grid">
                <article class="ab-card ab-card-hover ab-card-pad">
                    <div class="service-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"/><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"/><circle cx="20" cy="10" r="2"/></svg>
                    </div>
                    <h3 style="margin: 0 0 8px; font-size: 17px; color: var(--ab-forest-900);">Clínica Geral &amp; Preventiva</h3>
                    <p style="margin: 0 0 16px; font-size: 14px; color: var(--ab-ink-500);">Consultas detalhadas, check-ups geriátricos, certificação sanitária nacional/internacional e acompanhamento contínuo.</p>
                    <a href="{{ route('portal.appointments.create') }}" style="font-size: 13.5px; font-weight: 600; color: var(--ab-forest-700);">Agendar consulta &rarr;</a>
                </article>

                <article class="ab-card ab-card-hover ab-card-pad">
                    <div class="service-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/></svg>
                    </div>
                    <h3 style="margin: 0 0 8px; font-size: 17px; color: var(--ab-forest-900);">Vacinação &amp; Imunização</h3>
                    <p style="margin: 0 0 16px; font-size: 14px; color: var(--ab-ink-500);">Vacinas com rastreabilidade de lote, calendário automático de doses e lembretes pelo WhatsApp.</p>
                    <a href="{{ route('portal.vaccinations.index') }}" style="font-size: 13.5px; font-weight: 600; color: var(--ab-forest-700);">Ver carteira digital &rarr;</a>
                </article>

                <article class="ab-card ab-card-hover ab-card-pad">
                    <div class="service-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </div>
                    <h3 style="margin: 0 0 8px; font-size: 17px; color: var(--ab-forest-900);">Exames &amp; Laudos em PDF</h3>
                    <p style="margin: 0 0 16px; font-size: 14px; color: var(--ab-ink-500);">Histórico digital completo de exames laboratoriais e de imagem liberado com segurança pela veterinária.</p>
                    <a href="{{ route('portal.exams.index') }}" style="font-size: 13.5px; font-weight: 600; color: var(--ab-forest-700);">Acessar resultados &rarr;</a>
                </article>

                <article class="ab-card ab-card-hover ab-card-pad">
                    <div class="service-icon" style="background: var(--ab-terracotta-100); color: var(--ab-terracotta-700);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    </div>
                    <h3 style="margin: 0 0 8px; font-size: 17px; color: var(--ab-forest-900);">Banho &amp; Tosa Botânico</h3>
                    <p style="margin: 0 0 16px; font-size: 14px; color: var(--ab-ink-500);">Cosmética suave hipoalergênica, ambiente calmo e agendamento online por porte integrado à agenda oficial.</p>
                    <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" style="font-size: 13.5px; font-weight: 600; color: var(--ab-terracotta-700);">Ver serviços online &rarr;</a>
                </article>
            </div>

            @if($featuredServices->isNotEmpty())
                <div style="margin-top: 28px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                    <span style="font-size: 13px; font-weight: 600; color: var(--ab-ink-500);">Disponíveis para reserva online:</span>
                    @foreach($featuredServices as $svc)
                        <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-badge ab-badge-sand" style="min-height: 44px; padding: 8px 14px;">
                            {{ $svc['name'] }} · R$ {{ number_format($svc['unit_price'], 2, ',', '.') }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section id="clinica" class="section">
        <div class="ab-container split-grid">
            <div class="media-card">
                <picture>
                    <source srcset="{{ asset('img/editorial/pet-spa.webp') }}" type="image/webp">
                    <img src="{{ asset('img/editorial/pet-spa.jpg') }}" alt="Ambiente acolhedor do {{ branding('clinic_name', 'Amigo Bicho') }}" width="1152" height="864" loading="lazy" decoding="async">
                </picture>
            </div>

            <div>
                <span class="ab-eyebrow">Sobre a Clínica</span>
                <h2 class="section-title" style="margin: 12px 0 16px;">Um espaço calmo, transparente e feito para durar</h2>
                <p style="color: var(--ab-ink-500); margin: 0 0 14px;">
                    Unimos medicina veterinária baseada em evidências, acolhimento genuíno e tecnologia discreta para manter o tutor informado em cada etapa do cuidado clínico.
                </p>
                <p style="color: var(--ab-ink-500); margin: 0;">
                    Cada exame, receita e certificado sanitário emitido pela equipe permanece privado por padrão e só aparece no Portal do Tutor após publicação expressa da profissional responsável.
                </p>

                @if($veterinarians->isNotEmpty())
                    <div class="vet-list">
                        @foreach($veterinarians as $vet)
                            @php
                                $parts = preg_split('/\s+/', trim($vet->name));
                                $initials = strtoupper(mb_substr($parts[0] ?? 'V', 0, 1) . mb_substr(end($parts) ?: '', 0, 1));
                            @endphp
                            <div class="vet-card">
                                <div class="vet-avatar" aria-hidden="true">{{ $initials }}</div>
                                <div>
                                    <div style="font-weight: 700; color: var(--ab-forest-900);">{{ $vet->name }}</div>
                                    <div style="font-size: 13px; color: var(--ab-ink-500);">
                                        {{ $vet->display_job_title ?: 'Médica(o) Veterinária(o)' }}
                                        @if($vet->formatted_crmv)
                                            · <strong>{{ $vet->formatted_crmv }}</strong>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if($featuredProducts->isNotEmpty())
        <section class="section section-sand">
            <div class="ab-container">
                <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 16px; margin-bottom: 28px;">
                    <div class="section-head" style="margin-bottom: 0;">
                        <span class="ab-eyebrow">Loja &amp; Farmácia</span>
                        <h2 class="section-title">Destaques disponíveis para retirada ou entrega</h2>
                    </div>
                    <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-outline ab-btn-sm">Ver catálogo completo &rarr;</a>
                </div>

                <div class="services-grid">
                    @foreach($featuredProducts as $prod)
                        <article class="ab-card ab-card-hover ab-card-pad" style="display: flex; flex-direction: column;">
                            <span class="ab-badge ab-badge-sand" style="align-self: flex-start; margin-bottom: 10px;">{{ $prod['category_name'] }}</span>
                            <h3 style="margin: 0 0 8px; font-size: 16px; color: var(--ab-forest-900);">
                                <a href="{{ route('public.store.product', $prod['id']) }}">{{ $prod['name'] }}</a>
                            </h3>
                            <p style="margin: 0 0 16px; font-size: 13.5px; color: var(--ab-ink-500); flex: 1;">
                                {{ \Illuminate\Support\Str::limit($prod['description'] ?: 'Produto selecionado pela equipe veterinária.', 95) }}
                            </p>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 12px; border-top: 1px solid var(--ab-sand-100);">
                                <strong class="font-display tabular" style="font-size: 20px; color: var(--ab-forest-900);">
                                    R$ {{ number_format($prod['unit_price'], 2, ',', '.') }}
                                </strong>
                                <a href="{{ route('public.store.product', $prod['id']) }}" class="ab-btn ab-btn-secondary ab-btn-sm" aria-label="Ver detalhes de {{ $prod['name'] }}">Detalhes</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="section">
        <div class="ab-container">
            <div class="eco-banner">
                <div>
                    <span class="ab-badge" style="background: rgba(212,162,83,0.18); color: #F3D396; border-color: rgba(243,211,150,0.42);">
                        Experiência Integrada
                    </span>
                    <h2 class="font-display" style="font-size: clamp(1.6rem, 3vw, 2.25rem); margin: 14px 0 12px; color: #fff;">
                        Loja Virtual e Portal do Tutor conectados ao prontuário
                    </h2>
                    <p style="color: rgba(250,248,244,0.88); margin: 0; max-width: 54ch;">
                        Explore o catálogo público livremente, monte seu carrinho e finalize com identificação segura por código OTP no WhatsApp e pagamento via PIX.
                    </p>
                    <div class="eco-features">
                        <div class="eco-feature-item">
                            <span class="eco-pill-check" aria-hidden="true">&#10003;</span>
                            <span>Acesso exclusivo por código OTP no WhatsApp (sem senhas para decorar)</span>
                        </div>
                        <div class="eco-feature-item">
                            <span class="eco-pill-check" aria-hidden="true">&#10003;</span>
                            <span>Preços e estoque sempre validados em tempo real no servidor da clínica</span>
                        </div>
                        <div class="eco-feature-item">
                            <span class="eco-pill-check" aria-hidden="true">&#10003;</span>
                            <span>Retirada rápida na clínica ou entrega com taxa fixa e conferência</span>
                        </div>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                        <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-lg" style="background: var(--ab-sand-100); color: var(--ab-forest-900);">
                            Abrir Loja Virtual
                        </a>
                        <a href="{{ $tutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-btn ab-btn-lg" style="background: rgba(255,255,255,0.12); color: #fff; border-color: rgba(255,255,255,0.28);">
                            {{ $tutor ? 'Acessar Meu Portal' : 'Entrar no Portal do Tutor' }}
                        </a>
                    </div>
                </div>
                <div style="border-radius: 20px; overflow: hidden; border: 1px solid rgba(255,255,255,0.16); aspect-ratio: 4/3;">
                    <picture>
                        <source srcset="{{ asset('img/editorial/store-editorial.webp') }}" type="image/webp">
                        <img src="{{ asset('img/editorial/store-editorial.jpg') }}" alt="Produtos veterinários curados da Loja Virtual" width="1152" height="864" loading="lazy" decoding="async" style="width: 100%; height: 100%; object-fit: cover;">
                    </picture>
                </div>
            </div>
        </div>
    </section>

    <section id="contato" class="section section-sand">
        <div class="ab-container">
            <div class="section-head">
                <span class="ab-eyebrow">Contato &amp; Agendamento</span>
                <h2 class="section-title">Onde nos encontrar e como agendar</h2>
                <p class="section-sub">Tutores cadastrados escolhem horários em tempo real no Portal do Tutor; para primeiro atendimento, fale diretamente com a recepção da unidade.</p>
            </div>

            <div class="contact-grid">
                <div class="branches-stack">
                    @forelse($branches as $branch)
                        @php
                            $addr = collect([
                                trim(($branch->address ?? '') . ($branch->number ? ', ' . $branch->number : '')),
                                $branch->neighborhood,
                                trim(($branch->city ?? '') . ($branch->state ? ' - ' . $branch->state : '')),
                            ])->filter()->implode(' · ');
                            $telDigits = preg_replace('/\D+/', '', (string) ($branch->phone ?? ''));
                        @endphp
                        <div class="ab-card ab-card-pad">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px;">
                                <h3 style="margin: 0; font-size: 18px; color: var(--ab-forest-900);">{{ $branch->name }}</h3>
                                @if($branch->is_main)
                                    <span class="ab-badge ab-badge-success">Unidade Principal</span>
                                @endif
                            </div>

                            @if($addr)
                                <div class="info-row">
                                    <div class="info-row-icon" aria-hidden="true">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    </div>
                                    <div>
                                        <div style="font-weight: 600; font-size: 13.5px; color: var(--ab-forest-900);">Endereço</div>
                                        <div style="font-size: 13.5px; color: var(--ab-ink-500);">{{ $addr }}</div>
                                    </div>
                                </div>
                            @endif

                            <div class="info-row">
                                <div class="info-row-icon" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                </div>
                                <div>
                                    <div style="font-weight: 600; font-size: 13.5px; color: var(--ab-forest-900);">Horário de Atendimento</div>
                                    <div style="font-size: 13.5px; color: var(--ab-ink-500);">
                                        {{ ($storeConfig['business_hours_start'] ?? '08:00') }} às {{ ($storeConfig['business_hours_end'] ?? '18:00') }}
                                    </div>
                                </div>
                            </div>

                            @if($branch->phone)
                                <div class="info-row">
                                    <div class="info-row-icon" aria-hidden="true">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                    </div>
                                    <div>
                                        <div style="font-weight: 600; font-size: 13.5px; color: var(--ab-forest-900);">Telefone / WhatsApp</div>
                                        <div style="font-size: 14px; color: var(--ab-ink-800);">
                                            <a href="tel:{{ $telDigits }}" style="font-weight: 600; color: var(--ab-forest-700);">{{ $branch->phone }}</a>
                                        </div>
                                        @if($branch->email)
                                            <div style="font-size: 13px; color: var(--ab-ink-500); margin-top: 2px;">{{ $branch->email }}</div>
                                        @endif
                                    </div>
                                </div>
                            @elseif($branch->email)
                                <div class="info-row">
                                    <div class="info-row-icon" aria-hidden="true">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                                    </div>
                                    <div>
                                        <div style="font-weight: 600; font-size: 13.5px; color: var(--ab-forest-900);">E-mail</div>
                                        <div style="font-size: 13.5px; color: var(--ab-ink-500);">{{ $branch->email }}</div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="ab-card ab-card-pad">
                            <h3 style="margin: 0 0 8px; font-size: 18px; color: var(--ab-forest-900);">{{ branding('clinic_name', 'Amigo Bicho') }}</h3>
                            <p style="margin: 0; font-size: 14px; color: var(--ab-ink-500);">
                                Atendimento presencial, retirada de pedidos online e agendamentos integrados pelo Portal do Tutor.
                            </p>
                        </div>
                    @endforelse
                </div>

                <div class="ab-card ab-card-pad contact-panel-card">
                    <div>
                        <h3 style="margin: 0 0 6px; font-size: 19px; color: var(--ab-forest-900);">Agendamento e Atendimento</h3>
                        <p style="margin: 0; font-size: 14px; color: var(--ab-ink-500);">
                            Todos os agendamentos confirmados pelo site passam pela validação real de disponibilidade da equipe veterinária.
                        </p>
                    </div>

                    <div class="contact-channel-box">
                        <span class="ab-badge ab-badge-success" style="margin-bottom: 10px;">Agendamento Online em Tempo Real</span>
                        <h4 style="margin: 0 0 6px; font-size: 16px; color: var(--ab-forest-900);">Já tem cadastro na clínica?</h4>
                        <p style="margin: 0 0 14px; font-size: 13.5px; color: var(--ab-ink-500);">
                            Entre com seu WhatsApp via código OTP (sem senha) para escolher veterinária, data e horário disponíveis direto na agenda oficial.
                        </p>
                        <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                            <a href="{{ route('portal.appointments.create') }}" class="ab-btn ab-btn-primary ab-btn-sm">
                                Agendar Consulta no Portal
                            </a>
                            <a href="{{ route('public.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-secondary ab-btn-sm">
                                Serviços Online
                            </a>
                        </div>
                    </div>

                    <div class="contact-channel-box">
                        <span class="ab-badge ab-badge-sand" style="margin-bottom: 10px;">Primeiro Atendimento</span>
                        <h4 style="margin: 0 0 6px; font-size: 16px; color: var(--ab-forest-900);">Ainda não tem cadastro no Portal?</h4>
                        <p style="margin: 0 0 12px; font-size: 13.5px; color: var(--ab-ink-500);">
                            Para realizar seu primeiro agendamento e cadastrar seu pet com segurança, entre em contato diretamente com a recepção da clínica pelos canais ao lado.
                        </p>
                        @if($mainBranch && $mainBranch->phone)
                            @php $mainDigits = preg_replace('/\D+/', '', (string) $mainBranch->phone); @endphp
                            <a href="tel:{{ $mainDigits }}" class="ab-btn ab-btn-outline ab-btn-sm">
                                Falar com a Recepção ({{ $mainBranch->phone }})
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
