@extends('layouts.public', ['title' => 'A Clínica & Corpo Clínico'])

@section('content')
<section class="ab-page-hero" aria-labelledby="clinic-page-heading">
    <div class="ab-v2-container">
        <span class="ab-eyebrow">A Clínica Amigo Bicho</span>
        <h1 id="clinic-page-heading">Uma clínica pensada para acalmar, não para estressar</h1>
        <p>
            Unimos acolhimento humano, medicina veterinária baseada em evidências e tecnologia digital que respeita integralmente a privacidade dos dados clínicos do seu pet.
        </p>
    </div>
</section>

<section class="ab-section-v2" aria-label="Filosofia e privacidade clínica">
    <div class="ab-v2-container">
        <div class="ab-clinic-split-v2">
            <div class="ab-clinic-media-v2">
                <picture>
                    <source srcset="{{ asset('img/editorial/pet-spa.webp') }}" type="image/webp">
                    <img src="{{ asset('img/editorial/pet-spa.jpg') }}" alt="Cão tranquilo envolto em toalha macia em ambiente botânico acolhedor" width="1152" height="864" decoding="async">
                </picture>
            </div>

            <div>
                <span class="ab-eyebrow">Filosofia de Atendimento</span>
                <h2 class="font-display" style="margin: 10px 0 12px; font-size: clamp(1.5rem, 2.6vw, 2.1rem); color: var(--ab-v2-green-dark); line-height: 1.18;">
                    Cuidado contínuo com transparência e proteção LGPD
                </h2>
                <p style="margin: 0 0 14px; font-size: 15px; color: var(--ab-ink-600); line-height: 1.65;">
                    Acreditamos que cuidar de um animal começa pelo respeito ao seu tempo e ao seu bem-estar. Cada consulta, vacina, exame ou banho é acompanhado com atenção individualizada pela nossa equipe.
                </p>
                <p style="margin: 0 0 20px; font-size: 15px; color: var(--ab-ink-600); line-height: 1.65;">
                    <strong>Privacidade clínica por padrão:</strong> todos os prontuários, exames laboratoriais e receitas permanecem privados até que o médico veterinário responsável aprove expressamente a publicação para o tutor no Portal — protegido por autenticação sem senha via código OTP no WhatsApp.
                </p>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
                    <div class="ab-card ab-card-pad" style="padding:16px;">
                        <strong style="display:block;color:var(--ab-v2-green-dark);margin-bottom:4px;">Prontuário &amp; Exames PDF</strong>
                        <span style="font-size:13px;color:var(--ab-ink-600);">Histórico clínico organizado e downloads autenticados com segurança.</span>
                    </div>
                    <div class="ab-card ab-card-pad" style="padding:16px;">
                        <strong style="display:block;color:var(--ab-v2-green-dark);margin-bottom:4px;">Acesso via WhatsApp OTP</strong>
                        <span style="font-size:13px;color:var(--ab-ink-600);">Identificação do tutor por código temporário exclusivo, sem senhas vulneráveis.</span>
                    </div>
                </div>
            </div>
        </div>

        <div style="margin-top: 48px;">
            <span class="ab-eyebrow">Corpo Clínico</span>
            <h2 class="font-display" style="margin: 8px 0 6px; font-size: clamp(1.5rem, 2.5vw, 2.05rem); color: var(--ab-v2-green-dark);">
                Médicos veterinários responsáveis
            </h2>
            <p style="margin: 0; font-size: 14.5px; color: var(--ab-ink-600); max-width: 60ch;">
                Profissionais ativos registrados no Conselho Regional de Medicina Veterinária (CRMV).
            </p>

            @if($veterinarians->isNotEmpty())
                <div class="ab-vets-grid-v2">
                    @foreach($veterinarians as $vet)
                        <article class="ab-vet-card-v2">
                            <div class="ab-vet-avatar-v2" aria-hidden="true">{{ mb_strtoupper(mb_substr($vet->name, 0, 1)) }}</div>
                            <div style="min-width: 0;">
                                <h3 style="margin: 0; font-size: 15.5px; font-weight: 700; color: var(--ab-v2-green-dark);">{{ $vet->name }}</h3>
                                <p style="margin: 3px 0 0; font-size: 13px; color: var(--ab-ink-600);">
                                    {{ $vet->display_job_title ?? 'Médico(a) Veterinário(a)' }}
                                    @if($vet->formatted_crmv)
                                        &middot; <strong>{{ $vet->formatted_crmv }}</strong>
                                    @endif
                                </p>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="ab-card ab-card-pad" style="margin-top: 18px;">
                    <p style="margin: 0; color: var(--ab-ink-600); font-size: 14.5px;">
                        Nossa equipe veterinária está disponível para atendimento clínico, vacinação e acompanhamento preventivo. <a href="{{ route('public.contact') }}" style="color:var(--ab-v2-green-dark);font-weight:700;text-decoration:underline;">Veja nossos canais de contato</a>.
                    </p>
                </div>
            @endif
        </div>
    </div>
</section>
@endsection
