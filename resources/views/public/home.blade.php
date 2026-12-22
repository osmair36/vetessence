@extends('layouts.public', ['title' => 'Clínica Veterinária & Pet Shop'])

@push('styles')
<link rel="preload" as="image" type="image/webp" href="{{ asset('img/editorial/hero-pets-together.webp') }}" imagesrcset="{{ asset('img/editorial/hero-pets-together-768.webp') }} 768w, {{ asset('img/editorial/hero-pets-together.webp') }} 1344w" imagesizes="(max-width: 1023px) 100vw, 560px" fetchpriority="high">
@endpush

@section('content')
<section class="ab-v2-hero" aria-labelledby="hero-heading">
    <div class="ab-v2-container ab-v2-hero-grid">
        <div class="ab-v2-hero-copy">
            <h1 id="hero-heading" class="ab-v2-hero-title">
                Medicina Veterinária<br>
                com
                <span class="ab-v2-hero-script-wrap">
                    <span class="ab-v2-hero-script">Acolhimento</span>
                    <svg class="ab-v2-hero-heart" width="32" height="30" viewBox="0 0 36 34" fill="none" aria-hidden="true">
                        <path d="M18 30.2C14.8 27.6 5.2 21.1 3.7 13.4C2.6 7.8 6.8 3.6 11.7 3.8C14.7 3.9 16.9 5.9 18 8.2C19.1 5.9 21.3 3.9 24.3 3.8C29.2 3.6 33.4 7.8 32.3 13.4C30.8 21.1 21.2 27.6 18 30.2Z" stroke="#E5A922" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            </h1>

            <p class="ab-v2-hero-sub">
                Cuidado clínico de excelência para quem faz parte da sua família.
            </p>

            <p class="ab-v2-hero-desc">
                Consultas veterinárias, vacinação com controle automático de doses, exames laboratoriais com laudo digital em PDF e spa botânico — tudo conectado ao seu Portal do Tutor via WhatsApp.
            </p>

            <div class="ab-v2-hero-actions">
                <a href="{{ route('portal.appointments.create') }}" class="ab-v2-cta ab-v2-cta-green">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg>
                    <span>Agendar Consulta</span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>

                <a href="{{ route('public.store.index') }}" class="ab-v2-cta ab-v2-cta-gold">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="19" cy="20" r="1.5"/><path d="M2 3h3.2l2.4 11.4a1.8 1.8 0 0 0 1.8 1.4h8.8a1.8 1.8 0 0 0 1.75-1.4L21.5 7H6.2"/></svg>
                    <span>Explorar Loja Virtual</span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </div>
        </div>

        <div class="ab-v2-hero-visual">
            <div class="ab-v2-hero-photo-frame">
                <picture>
                    <source srcset="{{ asset('img/editorial/hero-pets-together-768.webp') }} 768w, {{ asset('img/editorial/hero-pets-together.webp') }} 1344w" sizes="(max-width: 1023px) 100vw, 560px" type="image/webp">
                    <img src="{{ asset('img/editorial/hero-pets-together.jpg') }}"
                         alt="Cachorro golden retriever sorrindo ao lado de um gato tigrado em ambiente iluminado e acolhedor"
                         width="1344"
                         height="756"
                         fetchpriority="high"
                         decoding="async">
                </picture>
                <div class="ab-v2-hero-slogan" aria-hidden="true">
                    <span class="ab-v2-hero-slogan-text">Seu pet<br>sempre bem!</span>
                    <span class="ab-v2-hero-slogan-icons">
                        <svg width="24" height="22" viewBox="0 0 36 34" fill="none"><path d="M18 30.2C14.8 27.6 5.2 21.1 3.7 13.4C2.6 7.8 6.8 3.6 11.7 3.8C14.7 3.9 16.9 5.9 18 8.2C19.1 5.9 21.3 3.9 24.3 3.8C29.2 3.6 33.4 7.8 32.3 13.4C30.8 21.1 21.2 27.6 18 30.2Z" stroke="#4F9A27" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="#E3921B"><circle cx="7" cy="9.5" r="2.1"/><circle cx="11" cy="6.2" r="2.1"/><circle cx="15.5" cy="6.8" r="2.1"/><circle cx="18.5" cy="10.8" r="2"/><path d="M12 11.2c-3 0-5.4 2.5-5.4 5.2 0 1.7 1.3 2.8 2.9 2.8 1.1 0 1.8-.4 2.5-.4s1.4.4 2.5.4c1.6 0 2.9-1.1 2.9-2.8 0-2.7-2.4-5.2-5.4-5.2Z"/></svg>
                    </span>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="ab-v2-strip-section" aria-label="Destaques do Atendimento Integrado">
    <div class="ab-v2-container">
        <div class="ab-v2-strip-card">
            <div class="ab-v2-strip-item">
                <span class="ab-v2-strip-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>
                </span>
                <span class="ab-v2-strip-text">
                    <strong>Prontuário digital</strong>
                    e exames em PDF
                </span>
            </div>

            <div class="ab-v2-strip-item">
                <span class="ab-v2-strip-icon ab-v2-strip-icon-whatsapp" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2Zm5.76 14.08c-.24.68-1.41 1.3-1.95 1.38-.51.07-1.15.1-1.85-.12-.43-.14-.98-.32-1.69-.63-2.97-1.28-4.91-4.27-5.06-4.47-.15-.2-1.21-1.61-1.21-3.07 0-1.46.77-2.18 1.04-2.47.27-.3.59-.37.79-.37h.57c.18 0 .43-.07.67.51.25.59.84 2.05.91 2.2.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.06 1.13 1.01 2.09 1.32 2.39 1.47.3.15.47.12.64-.07.17-.2.74-.86.94-1.16.2-.3.4-.25.67-.15.27.1 1.73.82 2.03.96.3.15.49.22.57.35.07.12.07.72-.17 1.4Z"/></svg>
                </span>
                <span class="ab-v2-strip-text">
                    <strong>Acesso seguro</strong>
                    sem senha pelo WhatsApp
                </span>
            </div>

            <div class="ab-v2-strip-item">
                <span class="ab-v2-strip-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.5 7.4 7.1a2.2 2.2 0 0 0 3.1 3.1L12 8.7l1.5 1.5a2.2 2.2 0 0 0 3.1-3.1L12 2.5Zm0 19 4.6-4.6a2.2 2.2 0 0 0-3.1-3.1L12 15.3l-1.5-1.5a2.2 2.2 0 0 0-3.1 3.1L12 21.5Zm-9.5-9.5 4.6 4.6a2.2 2.2 0 0 0 3.1-3.1L8.7 12l1.5-1.5a2.2 2.2 0 0 0-3.1-3.1L2.5 12Zm19 0-4.6-4.6a2.2 2.2 0 0 0-3.1 3.1l1.5 1.5-1.5 1.5a2.2 2.2 0 0 0 3.1 3.1l4.6-4.6Z"/></svg>
                </span>
                <span class="ab-v2-strip-text">
                    <strong>PIX</strong>
                    Pagamento rápido e seguro
                </span>
            </div>

            <div class="ab-v2-strip-item">
                <span class="ab-v2-strip-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><circle cx="7" cy="9.5" r="2.1"/><circle cx="11" cy="6.2" r="2.1"/><circle cx="15.5" cy="6.8" r="2.1"/><circle cx="18.5" cy="10.8" r="2"/><path d="M12 11.2c-3 0-5.4 2.5-5.4 5.2 0 1.7 1.3 2.8 2.9 2.8 1.1 0 1.8-.4 2.5-.4s1.4.4 2.5.4c1.6 0 2.9-1.1 2.9-2.8 0-2.7-2.4-5.2-5.4-5.2Z"/></svg>
                </span>
                <span class="ab-v2-strip-text">
                    <strong>Produtos e banho</strong>
                    com reserva imediata
                </span>
            </div>

            <div class="ab-v2-strip-item">
                <span class="ab-v2-strip-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg>
                </span>
                <span class="ab-v2-strip-text">
                    <strong>Atendimento</strong>
                    Integrado
                </span>
            </div>
        </div>
    </div>
</section>
@endsection
