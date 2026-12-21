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
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/amigobicho-design-system.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pwa.css') }}">
    @stack('styles')
</head>
<body class="has-bottom-nav">
<a href="#conteudo-principal" class="ab-skip-link">Pular para o conteúdo principal</a>
@php
    $clinicName = branding('clinic_name', 'Amigo Bicho');
    $customLogoPath = branding('logo_path');
    $logoUrl = $customLogoPath ? asset($customLogoPath) : asset('img/logo-amigobicho-sm.png');
    $useDefaultLogoWebp = !$customLogoPath;
    $currentRoute = request()->route()?->getName() ?? '';
    $navTutor = $tutor ?? Auth::guard('tutor')->user();
    $navCartCount = (int) ($cartCount ?? 0);
@endphp

<header class="ab-navbar">
    <div class="ab-container ab-navbar-inner">
        <a href="{{ route('login') }}" class="ab-brand" title="Área da Equipe — Acessar sistema administrativo" aria-label="{{ $clinicName }} — Clínica Veterinária e Pet Shop (acessar login da equipe)">
            <span class="ab-brand-mark">
                @if($useDefaultLogoWebp)
                    <picture>
                        <source srcset="{{ asset('img/logo-amigobicho-sm.webp') }}" type="image/webp">
                        <img src="{{ $logoUrl }}" alt="" width="42" height="42" decoding="async">
                    </picture>
                @else
                    <img src="{{ $logoUrl }}" alt="" width="42" height="42" decoding="async">
                @endif
            </span>
            <span class="ab-brand-text">
                <span class="ab-brand-name">{{ $clinicName }}</span>
                <span class="ab-brand-sub">Clínica Veterinária &amp; Pet Shop</span>
            </span>
        </a>

        <nav class="ab-nav-links" aria-label="Menu principal">
            <a href="{{ route('home') }}" class="ab-nav-link {{ $currentRoute === 'home' ? 'active' : '' }}" @if($currentRoute === 'home') aria-current="page" @endif>Início</a>
            <a href="{{ route('home') }}#servicos" class="ab-nav-link">Serviços</a>
            <a href="{{ route('home') }}#clinica" class="ab-nav-link">A Clínica</a>
            <a href="{{ route('public.store.index') }}" class="ab-nav-link {{ str_starts_with($currentRoute, 'public.store.') ? 'active' : '' }}" @if(str_starts_with($currentRoute, 'public.store.')) aria-current="page" @endif>Loja Virtual</a>
            <a href="{{ route('home') }}#contato" class="ab-nav-link">Contato</a>
        </nav>

        <div class="ab-nav-actions">
            <a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-btn ab-btn-secondary ab-btn-sm hide-mobile">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                {{ $navTutor ? 'Meu Portal' : 'Portal do Tutor' }}
            </a>
            <a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-icon-btn" aria-label="Abrir carrinho{{ $navCartCount > 0 ? ' com ' . $navCartCount . ' itens' : '' }}" title="Carrinho">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                @if($navCartCount > 0)
                    <span class="ab-icon-badge">{{ $navCartCount > 99 ? '99+' : $navCartCount }}</span>
                @endif
            </a>
        </div>
    </div>
</header>

@if (session('status') || $errors->any())
    <div class="ab-container" style="padding-top: 18px;">
        @if (session('status'))
            <div role="status" style="padding: 14px 18px; border-radius: 14px; background: var(--ab-success-bg); border: 1px solid var(--ab-success-border); color: var(--ab-success-text); font-size: 14px; font-weight: 500; margin-bottom: 10px;">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" style="padding: 14px 18px; border-radius: 14px; background: var(--ab-danger-bg); border: 1px solid var(--ab-danger-border); color: var(--ab-danger-text); font-size: 14px;">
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
        <div class="ab-container" style="padding-top: 16px;">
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

<footer class="ab-footer">
    <div class="ab-container">
        <div class="ab-footer-grid">
            <div>
                <div class="ab-brand" style="margin-bottom: 14px;">
                    <span class="ab-brand-mark">
                        @if($useDefaultLogoWebp)
                            <picture>
                                <source srcset="{{ asset('img/logo-amigobicho-sm.webp') }}" type="image/webp">
                                <img src="{{ $logoUrl }}" alt="" width="42" height="42" loading="lazy" decoding="async">
                            </picture>
                        @else
                            <img src="{{ $logoUrl }}" alt="" width="42" height="42" loading="lazy" decoding="async">
                        @endif
                    </span>
                    <span class="ab-brand-text">
                        <span class="ab-brand-name" style="color: #fff;">{{ $clinicName }}</span>
                        <span class="ab-brand-sub" style="color: rgba(250,248,244,0.65);">Clínica Veterinária &amp; Pet Shop</span>
                    </span>
                </div>
                <p style="font-size: 14px; max-width: 34ch; margin: 0; color: rgba(250,248,244,0.72);">
                    Medicina veterinária acolhedora, farmácia confiável e acompanhamento digital seguro para o bem-estar do seu pet.
                </p>
            </div>
            <div>
                <h2 class="ab-footer-heading">Navegação</h2>
                <ul>
                    <li><a href="{{ route('home') }}">Página Inicial</a></li>
                    <li><a href="{{ route('home') }}#servicos">Serviços Clínicos</a></li>
                    <li><a href="{{ route('home') }}#clinica">Corpo Clínico</a></li>
                    <li><a href="{{ route('home') }}#contato">Contato &amp; Unidades</a></li>
                </ul>
            </div>
            <div>
                <h2 class="ab-footer-heading">Experiência Digital</h2>
                <ul>
                    <li><a href="{{ route('public.store.index') }}">Loja Virtual Pública</a></li>
                    <li><a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}">Meu Carrinho</a></li>
                    <li><a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}">Portal do Tutor (OTP)</a></li>
                    <li><a href="{{ route('pwa.install') }}">Instalar Aplicativo (PWA)</a></li>
                </ul>
            </div>
            <div>
                <h2 class="ab-footer-heading">Equipe &amp; Acesso</h2>
                <ul>
                    <li><a href="{{ route('login') }}">Área da Equipe</a></li>
                    <li><a href="{{ route('online-store.identify') }}">Acesso via Link WhatsApp</a></li>
                </ul>
            </div>
        </div>
        <div class="ab-footer-bottom">
            <span>&copy; {{ date('Y') }} {{ $clinicName }}. Todos os direitos reservados.</span>
            <span>Autenticação de tutores exclusivamente por código OTP via WhatsApp</span>
        </div>
    </div>
</footer>

<nav class="ab-bottom-nav" aria-label="Navegação mobile">
    <a href="{{ route('home') }}" class="ab-bottom-nav-item {{ $currentRoute === 'home' ? 'active' : '' }}" @if($currentRoute === 'home') aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
        <span>Início</span>
    </a>
    <a href="{{ route('home') }}#servicos" class="ab-bottom-nav-item">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        <span>Serviços</span>
    </a>
    <a href="{{ route('public.store.index') }}" class="ab-bottom-nav-item {{ in_array($currentRoute, ['public.store.index', 'public.store.product'], true) ? 'active' : '' }}" @if(in_array($currentRoute, ['public.store.index', 'public.store.product'], true)) aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
        <span>Loja</span>
    </a>
    <a href="{{ $navTutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-bottom-nav-item {{ $currentRoute === 'public.store.cart' ? 'active' : '' }}" @if($currentRoute === 'public.store.cart') aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        <span>Carrinho{{ $navCartCount > 0 ? ' (' . $navCartCount . ')' : '' }}</span>
    </a>
    <a href="{{ $navTutor ? route('portal.dashboard') : route('portal.login') }}" class="ab-bottom-nav-item">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        <span>Portal</span>
    </a>
</nav>

<script src="{{ asset('js/smart-back.js') }}?v={{ filemtime(public_path('js/smart-back.js')) }}" defer></script>
<script src="{{ asset('js/pwa.js') }}" defer></script>
@stack('scripts')
</body>
</html>
