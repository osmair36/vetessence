<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#163026">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ branding('clinic_name', 'Amigo Bicho') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Clínica Veterinária & Pet Shop' }} — {{ branding('clinic_name', 'Amigo Bicho') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('img/pwa/apple-touch-icon.png') }}">
    <link rel="icon" type="image/x-icon" href="{{ branding_favicon_url() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600;700&family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/amigobicho-design-system.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pwa.css') }}">
    <link rel="stylesheet" href="{{ asset('css/homepage-redesign.css') }}?v={{ filemtime(public_path('css/homepage-redesign.css')) }}">
    @stack('styles')
</head>
@php
    $clinicName = branding('clinic_name', 'Amigo Bicho');
    $normalizedLogoPath = ltrim(trim((string) branding('logo_path', '')), '/');
    $defaultLogoPaths = ['', 'img/logo-amigobicho.png', 'img/logo-amigobicho-sm.png', 'img/logo-default.png'];
    $customLogoUrl = !in_array($normalizedLogoPath, $defaultLogoPaths, true) ? asset($normalizedLogoPath) : null;
    $currentRoute = request()->route()?->getName() ?? '';
    $isHomeRoute = $currentRoute === 'home';
    $navTutor = $tutor ?? Auth::guard('tutor')->user();
    $navCartCount = (int) ($cartCount ?? 0);
    $cartAriaLabel = 'Abrir carrinho' . ($navCartCount > 0 ? ' com ' . $navCartCount . ' itens' : '');

    $footerBrandFullName = stripos($clinicName, 'Clínica Veterinária') !== false
        ? $clinicName
        : $clinicName . ' - Clínica Veterinária e Pet Shop';

    $socialLinks = collect([
        'facebook' => [
            'label' => 'Facebook oficial ' . $clinicName,
            'url' => trim((string) branding('social_facebook', '')),
        ],
        'instagram' => [
            'label' => 'Instagram oficial ' . $clinicName,
            'url' => trim((string) branding('social_instagram', '')),
        ],
        'youtube' => [
            'label' => 'YouTube oficial ' . $clinicName,
            'url' => trim((string) branding('social_youtube', '')),
        ],
    ])->filter(fn (array $item) => $item['url'] !== '' && filter_var($item['url'], FILTER_VALIDATE_URL));
@endphp
<body class="has-bottom-nav {{ $isHomeRoute ? 'ab-home-single-screen' : '' }}">
<a href="#conteudo-principal" class="ab-skip-link">Pular para o conteúdo principal</a>

<header class="ab-v2-header">
    <div class="ab-v2-container ab-v2-header-inner">
        <a href="{{ route('home') }}" class="ab-v2-logo-link" title="{{ $clinicName }} — Página Inicial" aria-label="{{ $clinicName }} — Clínica Veterinária e Pet Shop, ir para a página inicial">
            @if($customLogoUrl)
                <img src="{{ $customLogoUrl }}" alt="{{ $clinicName }}" class="ab-v2-logo-custom" width="44" height="44" decoding="async">
                <span class="ab-v2-logo-custom-text">
                    <span class="ab-v2-logo-custom-name">{{ $clinicName }}</span>
                    <span class="ab-v2-logo-custom-sub">Clínica Veterinária &amp; Pet Shop</span>
                </span>
            @else
                <picture>
                    <source srcset="{{ asset('img/logo-amigobicho-header.webp') }}" type="image/webp">
                    <img src="{{ asset('img/logo-amigobicho-header.png') }}" alt="{{ $clinicName }} — Clínica Veterinária & Pet Shop" class="ab-v2-logo-img" width="210" height="58" fetchpriority="high" decoding="async">
                </picture>
                <span class="sr-only">{{ $clinicName }} — Clínica Veterinária e Pet Shop</span>
            @endif
        </a>

        <nav class="ab-v2-nav" aria-label="Menu principal">
            <a href="{{ route('home') }}" class="ab-v2-nav-item {{ $currentRoute === 'home' ? 'active' : '' }}" @if($currentRoute === 'home') aria-current="page" @endif>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3.2 2.8 10.7a1 1 0 0 0 .64 1.77H5v7.53A1 1 0 0 0 6 21h4.2v-5.2a1.8 1.8 0 0 1 3.6 0V21H18a1 1 0 0 0 1-1v-7.53h1.56a1 1 0 0 0 .64-1.77L12 3.2Z"/></svg>
                <span>Início</span>
            </a>
            <a href="{{ route('public.services') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.services' ? 'active' : '' }}" @if($currentRoute === 'public.services') aria-current="page" @endif>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="7" cy="9.5" r="2.1"/><circle cx="11" cy="6.2" r="2.1"/><circle cx="15.5" cy="6.8" r="2.1"/><circle cx="18.5" cy="10.8" r="2"/><path d="M12 11.2c-3 0-5.4 2.5-5.4 5.2 0 1.7 1.3 2.8 2.9 2.8 1.1 0 1.8-.4 2.5-.4s1.4.4 2.5.4c1.6 0 2.9-1.1 2.9-2.8 0-2.7-2.4-5.2-5.4-5.2Z"/></svg>
                <span>Serviços</span>
            </a>
            <a href="{{ route('public.clinic') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.clinic' ? 'active' : '' }}" @if($currentRoute === 'public.clinic') aria-current="page" @endif>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"/><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"/><circle cx="20" cy="10" r="2"/></svg>
                <span>A Clínica</span>
            </a>
            <a href="{{ route('public.store.index') }}" class="ab-v2-nav-item {{ str_starts_with($currentRoute, 'public.store.') ? 'active' : '' }}" @if(str_starts_with($currentRoute, 'public.store.')) aria-current="page" @endif>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="19" cy="20" r="1.5"/><path d="M2 3h3.2l2.4 11.4a1.8 1.8 0 0 0 1.8 1.4h8.8a1.8 1.8 0 0 0 1.75-1.4L21.5 7H6.2"/></svg>
                <span>Loja Virtual</span>
            </a>
            <a href="{{ route('public.contact') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.contact' ? 'active' : '' }}" @if($currentRoute === 'public.contact') aria-current="page" @endif>
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="4.5" width="19" height="15" rx="2.2"/><path d="m3.5 6.5 8.5 6 8.5-6"/></svg>
                <span>Contato</span>
            </a>
        </nav>

        <div class="ab-v2-header-actions">
            <a href="{{ route('login') }}" class="ab-v2-staff-btn ab-v2-staff-btn-header" title="Área da Equipe — Acessar sistema administrativo">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 11a3 3 0 1 0-2.99-3A3 3 0 0 0 16 11Zm-8 0a3 3 0 1 0-3-3 3 3 0 0 0 3 3Zm0 2c-2.67 0-8 1.34-8 4v2h10v-2c0-1.48.78-2.75 2-3.57A11.3 11.3 0 0 0 8 13Zm8 0c-.56 0-1.15.05-1.74.14 1.16.84 1.99 1.98 1.99 3.86v2H24v-2c0-2.66-5.33-4-8-4Z"/></svg>
                <span>Área da Equipe</span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
            <button type="button"
                    id="ab-mobile-menu-btn"
                    class="ab-v2-menu-toggle"
                    aria-expanded="false"
                    aria-controls="ab-mobile-drawer"
                    aria-label="Abrir menu de navegação">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/></svg>
            </button>
        </div>
    </div>

    <div id="ab-mobile-drawer" class="ab-v2-mobile-drawer" hidden>
        <div class="ab-v2-container">
            <nav class="ab-v2-mobile-drawer-list" aria-label="Menu mobile expandido">
                <a href="{{ route('home') }}" class="ab-v2-nav-item {{ $currentRoute === 'home' ? 'active' : '' }}" @if($currentRoute === 'home') aria-current="page" @endif>Início</a>
                <a href="{{ route('public.services') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.services' ? 'active' : '' }}" @if($currentRoute === 'public.services') aria-current="page" @endif>Serviços</a>
                <a href="{{ route('public.clinic') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.clinic' ? 'active' : '' }}" @if($currentRoute === 'public.clinic') aria-current="page" @endif>A Clínica</a>
                <a href="{{ route('public.store.index') }}" class="ab-v2-nav-item {{ str_starts_with($currentRoute, 'public.store.') ? 'active' : '' }}" @if(str_starts_with($currentRoute, 'public.store.')) aria-current="page" @endif>Loja Virtual</a>
                <a href="{{ route('public.contact') }}" class="ab-v2-nav-item {{ $currentRoute === 'public.contact' ? 'active' : '' }}" @if($currentRoute === 'public.contact') aria-current="page" @endif>Contato</a>
                <a href="{{ route('login') }}" class="ab-v2-staff-btn">Área da Equipe &rsaquo;</a>
            </nav>
            <div class="ab-v2-mobile-drawer-extra">
                <a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-btn ab-btn-secondary ab-btn-sm">
                    {{ $navTutor ? 'Meu Portal' : 'Portal do Tutor' }}
                </a>
                <a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-btn ab-btn-outline ab-btn-sm" aria-label="{{ $cartAriaLabel }}">
                    Carrinho{{ $navCartCount > 0 ? ' (' . $navCartCount . ')' : '' }}
                </a>
            </div>
        </div>
    </div>
</header>

@if (session('status') || $errors->any())
    <div class="ab-v2-container" style="padding-top: 14px;">
        @if (session('status'))
            <div role="status" style="padding: 12px 16px; border-radius: 12px; background: var(--ab-success-bg); border: 1px solid var(--ab-success-border); color: var(--ab-success-text); font-size: 14px; font-weight: 500; margin-bottom: 10px;">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" style="padding: 12px 16px; border-radius: 12px; background: var(--ab-danger-bg); border: 1px solid var(--ab-danger-border); color: var(--ab-danger-text); font-size: 14px;">
                <ul style="margin: 0; padding-left: 18px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

<main id="conteudo-principal" tabindex="-1">
    @if ($currentRoute !== 'home' && $currentRoute !== '')
        @php
            $publicBackFallback = in_array($currentRoute, ['public.store.product', 'public.store.cart'], true)
                ? route('public.store.index')
                : route('home');
        @endphp
        <div class="ab-v2-container" style="padding-top: 12px; padding-bottom: 10px;">
            <a href="{{ $publicBackFallback }}"
               data-fallback-url="{{ $publicBackFallback }}"
               id="public-back-btn"
               class="js-smart-back ab-btn ab-btn-secondary ab-btn-sm"
               title="Voltar para a tela anterior"
               aria-label="Voltar para a tela anterior"
               style="display: inline-flex; align-items: center; gap: 6px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                <span>Voltar</span>
            </a>
        </div>
    @endif
    @yield('content')
</main>

<footer class="ab-v2-footer">
    <div class="ab-v2-container ab-v2-footer-main">
        <div class="ab-v2-footer-grid">
            <div class="ab-v2-footer-col">
                @if($customLogoUrl)
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                        <img src="{{ $customLogoUrl }}" alt="{{ $clinicName }}" style="width:40px;height:40px;border-radius:10px;object-fit:cover;border:1.5px solid #DFA82A;" width="40" height="40" loading="lazy" decoding="async">
                        <span style="font-family:var(--ab-font-display);font-size:18px;font-weight:700;color:#fff;">{{ $clinicName }}</span>
                    </div>
                @else
                    <picture>
                        <source srcset="{{ asset('img/logo-amigobicho-footer.webp') }}" type="image/webp">
                        <img src="{{ asset('img/logo-amigobicho-footer.png') }}" alt="{{ $clinicName }}" class="ab-v2-footer-logo" width="160" height="44" loading="lazy" decoding="async">
                    </picture>
                @endif
                <p class="ab-v2-footer-sub">Clínica Veterinária &amp; Pet Shop</p>
                <p class="ab-v2-footer-desc">
                    Medicina veterinária acolhedora e acompanhamento digital seguro para o bem-estar do seu pet.
                </p>
            </div>

            <div class="ab-v2-footer-col">
                <h2 class="ab-v2-footer-heading">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
                    <span>Navegação</span>
                </h2>
                <ul class="ab-v2-footer-links">
                    <li><a href="{{ route('home') }}">Página Inicial</a></li>
                    <li><a href="{{ route('public.services') }}">Serviços Clínicos</a></li>
                    <li><a href="{{ route('public.clinic') }}">Corpo Clínico</a></li>
                    <li><a href="{{ route('public.contact') }}">Contato &amp; Unidades</a></li>
                </ul>
            </div>

            <div class="ab-v2-footer-col">
                <h2 class="ab-v2-footer-heading">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                    <span>Serviços Digitais</span>
                </h2>
                <ul class="ab-v2-footer-links">
                    <li><a href="{{ route('public.store.index') }}">Loja Virtual Pública</a></li>
                    <li>
                        <a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}" aria-label="{{ $cartAriaLabel }}">
                            Meu Carrinho{{ $navCartCount > 0 ? ' (' . $navCartCount . ')' : '' }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}">
                            {{ $navTutor ? 'Meu Portal (OTP)' : 'Portal do Tutor (OTP)' }}
                        </a>
                    </li>
                    <li><a href="{{ route('pwa.install') }}">Instalar Aplicativo (PWA)</a></li>
                </ul>
            </div>

            <div class="ab-v2-footer-col">
                <h2 class="ab-v2-footer-heading">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Equipe &amp; Acesso</span>
                </h2>
                <ul class="ab-v2-footer-links">
                    <li><a href="{{ route('login') }}">Área da Equipe</a></li>
                    <li><a href="{{ route('online-store.identify') }}">Acesso via Link WhatsApp</a></li>
                </ul>
            </div>

            <div class="ab-v2-footer-col">
                @if($socialLinks->isNotEmpty())
                    <div class="ab-v2-footer-social" aria-label="Redes sociais oficiais">
                        @foreach($socialLinks as $network => $item)
                            <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" class="ab-v2-social-btn" aria-label="{{ $item['label'] }}">
                                @if($network === 'facebook')
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4v-8.5Z"/></svg>
                                @elseif($network === 'instagram')
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
                                @else
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.58 7.19a2.5 2.5 0 0 0-1.76-1.77C18.25 5 12 5 12 5s-6.25 0-7.82.42a2.5 2.5 0 0 0-1.76 1.77C2 8.77 2 12 2 12s0 3.23.42 4.81a2.5 2.5 0 0 0 1.76 1.77C5.75 19 12 19 12 19s6.25 0 7.82-.42a2.5 2.5 0 0 0 1.76-1.77C22 15.23 22 12 22 12s0-3.23-.42-4.81ZM10 15V9l5.2 3-5.2 3Z"/></svg>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
                <p class="ab-v2-footer-copy">
                    &copy; {{ date('Y') }} {{ $footerBrandFullName }}. Todos os direitos reservados.
                </p>
            </div>
        </div>
    </div>

    <div class="ab-v2-footer-bar">
        <div class="ab-v2-container ab-v2-footer-bar-inner">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            <span>Autenticação de tutores exclusivamente por código OTP via WhatsApp</span>
        </div>
    </div>
</footer>

<nav class="ab-bottom-nav" aria-label="Navegação mobile">
    <a href="{{ route('home') }}" class="ab-bottom-nav-item {{ $currentRoute === 'home' ? 'active' : '' }}" @if($currentRoute === 'home') aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
        <span>Início</span>
    </a>
    <a href="{{ route('public.services') }}" class="ab-bottom-nav-item {{ $currentRoute === 'public.services' ? 'active' : '' }}" @if($currentRoute === 'public.services') aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        <span>Serviços</span>
    </a>
    <a href="{{ route('public.store.index') }}" class="ab-bottom-nav-item {{ in_array($currentRoute, ['public.store.index', 'public.store.product'], true) ? 'active' : '' }}" @if(in_array($currentRoute, ['public.store.index', 'public.store.product'], true)) aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
        <span>Loja</span>
    </a>
    <a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-bottom-nav-item {{ $currentRoute === 'public.store.cart' ? 'active' : '' }}" @if($currentRoute === 'public.store.cart') aria-current="page" @endif aria-label="{{ $cartAriaLabel }}">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        <span>Carrinho{{ $navCartCount > 0 ? ' (' . $navCartCount . ')' : '' }}</span>
    </a>
    <a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-bottom-nav-item">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        <span>{{ $navTutor ? 'Meu Portal' : 'Portal' }}</span>
    </a>
</nav>

<script>
(function () {
    var btn = document.getElementById('ab-mobile-menu-btn');
    var drawer = document.getElementById('ab-mobile-drawer');
    if (!btn || !drawer) return;
    btn.addEventListener('click', function () {
        var open = btn.getAttribute('aria-expanded') === 'true';
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        btn.setAttribute('aria-label', open ? 'Abrir menu de navegação' : 'Fechar menu de navegação');
        if (open) {
            drawer.classList.remove('is-open');
            drawer.hidden = true;
        } else {
            drawer.hidden = false;
            drawer.classList.add('is-open');
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && btn.getAttribute('aria-expanded') === 'true') {
            btn.click();
            btn.focus();
        }
    });
})();
</script>
<script src="{{ asset('js/smart-back.js') }}?v={{ filemtime(public_path('js/smart-back.js')) }}" defer></script>
<script src="{{ asset('js/pwa.js') }}" defer></script>
@stack('scripts')
</body>
</html>
