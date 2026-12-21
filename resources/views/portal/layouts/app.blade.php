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
    <title>{{ $title ?? 'Portal do Tutor' }} — {{ branding('clinic_name', 'Amigo Bicho') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('img/pwa/apple-touch-icon.png') }}">
    <link rel="icon" type="image/x-icon" href="{{ branding_favicon_url() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>{!! branding_css_vars() !!}</style>
    <link rel="stylesheet" href="{{ asset('css/portal-tailwind.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/amigobicho-design-system.css') }}">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pwa.css') }}">
    @stack('styles')
</head>
<body class="portal-body" data-portal-logged-out="{{ session('portal_logged_out') ? '1' : '0' }}">
    <a href="#conteudo-principal" class="ab-skip-link">Pular para o conteúdo principal</a>
    @php
        $clinicName = branding('clinic_name', 'Amigo Bicho');
        $logoUrl = branding_logo_url();
        $hasLogo = (bool) $logoUrl;
        $currentRoute = request()->route() ? (string) request()->route()->getName() : '';
        $portalTutor = Auth::guard('tutor')->user();
        $isAuthPage = (bool) ($isAuthPage ?? false);
        $portalUnreadNotifs = 0;
        $portalCartCount = 0;

        if ($portalTutor) {
            $portalUnreadNotifs = isset($unreadNotificationsCount)
                ? (int) $unreadNotificationsCount
                : (isset($unreadCount) ? (int) $unreadCount : app(\App\Services\Portal\PortalNotificationService::class)->unreadCount($portalTutor));

            if (isset($cartItemsCount)) {
                $portalCartCount = (int) $cartItemsCount;
            } elseif (\App\Support\SchemaCache::hasTable('portal_cart_items')) {
                $portalCartCount = (int) \App\Models\PortalCartItem::where('tutor_id', $portalTutor->id)->sum('quantity');
            }
        }

        $tutorInitials = 'AB';
        if ($portalTutor && !empty($portalTutor->name)) {
            $parts = preg_split('/\s+/', trim((string) $portalTutor->name));
            $tutorInitials = mb_strtoupper(mb_substr($parts[0] ?? 'T', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
        }

        $desktopNav = [
            ['route' => 'portal.dashboard', 'prefix' => 'portal.dashboard', 'icon' => 'fa-house', 'label' => 'Início'],
            ['route' => 'portal.pets.index', 'prefix' => 'portal.pets', 'icon' => 'fa-paw', 'label' => 'Pets'],
            ['route' => 'portal.appointments.index', 'prefix' => 'portal.appointments', 'icon' => 'fa-calendar-check', 'label' => 'Consultas'],
            ['route' => 'portal.documents.index', 'prefix' => 'portal.documents', 'icon' => 'fa-file-medical', 'label' => 'Documentos'],
            ['route' => 'portal.store.index', 'prefix' => 'portal.store', 'icon' => 'fa-store', 'label' => 'Loja'],
            ['route' => 'portal.orders.index', 'prefix' => 'portal.orders', 'icon' => 'fa-shopping-bag', 'label' => 'Pedidos'],
        ];
    @endphp

    {{-- Navbar Editorial --}}
    <header class="portal-navbar">
        <div class="portal-navbar-inner">
            <div class="flex items-center gap-5 min-w-0">
                <a href="{{ $portalTutor ? route('portal.dashboard') : route('home') }}" class="portal-brand">
                    <span class="portal-brand-mark">
                        @if(branding('logo_path'))
                            <img src="{{ $logoUrl }}" alt="" width="40" height="40" decoding="async">
                        @elseif($hasLogo)
                            <picture>
                                <source srcset="{{ asset('img/logo-amigobicho-sm.webp') }}" type="image/webp">
                                <img src="{{ asset('img/logo-amigobicho-sm.png') }}" alt="" width="40" height="40" decoding="async">
                            </picture>
                        @else
                            <i class="fas fa-paw text-[#163026] text-lg" aria-hidden="true"></i>
                        @endif
                    </span>
                    <span class="min-w-0">
                        <span class="portal-brand-name block truncate">{{ $clinicName }}</span>
                        <span class="portal-brand-sub hidden sm:block">Portal do Tutor</span>
                    </span>
                </a>

                @if($portalTutor)
                    <nav class="hidden lg:flex items-center gap-1" aria-label="Navegação principal do portal">
                        @foreach($desktopNav as $item)
                            @php
                                $active = $item['prefix'] === 'portal.documents'
                                    ? (str_starts_with($currentRoute, 'portal.documents') || str_starts_with($currentRoute, 'portal.exams') || str_starts_with($currentRoute, 'portal.prescriptions') || str_starts_with($currentRoute, 'portal.medical-records') || str_starts_with($currentRoute, 'portal.vaccinations'))
                                    : str_starts_with($currentRoute, $item['prefix']);
                            @endphp
                            <a href="{{ route($item['route']) }}"
                               @if($active) aria-current="page" @endif
                               class="portal-nav-link {{ $active ? 'active' : '' }}">
                                <i class="fas {{ $item['icon'] }} text-xs" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>

            @if($portalTutor)
                <div class="flex items-center gap-2">
                    <a href="{{ route('portal.cart.index') }}"
                       class="portal-icon-btn"
                       title="Carrinho"
                       aria-label="Abrir carrinho{{ $portalCartCount > 0 ? ' com ' . $portalCartCount . ' itens' : '' }}">
                        <i class="fas fa-shopping-bag text-sm" aria-hidden="true"></i>
                        @if($portalCartCount > 0)
                            <span class="portal-icon-badge portal-icon-badge--forest">
                                {{ $portalCartCount > 99 ? '99+' : $portalCartCount }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ route('portal.notifications.index') }}"
                       class="portal-icon-btn"
                       title="Notificações"
                       aria-label="Notificações{{ $portalUnreadNotifs > 0 ? ' (' . $portalUnreadNotifs . ' não lidas)' : '' }}">
                        <i class="fas fa-bell text-sm" aria-hidden="true"></i>
                        @if($portalUnreadNotifs > 0)
                            <span class="portal-icon-badge">
                                {{ $portalUnreadNotifs > 99 ? '99+' : $portalUnreadNotifs }}
                            </span>
                        @endif
                    </a>

                    @php
                        $accountNavActive = str_starts_with($currentRoute, 'portal.account') || str_starts_with($currentRoute, 'portal.preferences');
                    @endphp
                    <a href="{{ route('portal.account.show') }}"
                       class="portal-user-pill {{ $accountNavActive ? 'active' : '' }}"
                       @if($accountNavActive) aria-current="page" @endif
                       title="Minha Conta e Segurança"
                       aria-label="Minha Conta e Segurança — {{ $portalTutor->name }}">
                        <span class="portal-user-avatar" aria-hidden="true">{{ $tutorInitials }}</span>
                        <span class="hidden sm:inline max-w-[130px] truncate">{{ $portalTutor->name }}</span>
                    </a>

                    <form method="POST" action="{{ route('portal.logout') }}" class="m-0">
                        @csrf
                        <button type="submit"
                                class="portal-icon-btn text-[#5C6760] hover:text-[#9B2C2C] hover:border-[#F3CACA]"
                                title="Sair do Portal"
                                aria-label="Sair do Portal">
                            <i class="fas fa-sign-out-alt text-sm" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            @else
                <div class="flex items-center gap-2">
                    <a href="{{ route('home') }}" class="portal-nav-link">
                        <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                        <span>Site da Clínica</span>
                    </a>
                    <a href="{{ route('public.store.index') }}" class="portal-btn portal-btn-secondary text-sm hidden sm:inline-flex">
                        <i class="fas fa-store text-xs" aria-hidden="true"></i>
                        <span>Loja Virtual</span>
                    </a>
                </div>
            @endif
        </div>
    </header>

    {{-- Main content --}}
    <main id="conteudo-principal" tabindex="-1" class="portal-main {{ $isAuthPage ? 'portal-main--auth' : '' }}">
        @if ($portalTutor && !$isAuthPage && $currentRoute !== 'portal.dashboard')
            @php
                $portalBackFallback = route('portal.dashboard');
                if ($currentRoute !== '' && str_contains($currentRoute, '.')) {
                    $pParts = explode('.', $currentRoute);
                    $pAction = array_pop($pParts);
                    if ($pAction !== 'index' && count($pParts) > 0) {
                        $pParentIndex = implode('.', $pParts) . '.index';
                        if (\Illuminate\Support\Facades\Route::has($pParentIndex)) {
                            try {
                                $portalBackFallback = route($pParentIndex);
                            } catch (\Throwable $e) {
                                $portalBackFallback = route('portal.dashboard');
                            }
                        }
                    }
                }
            @endphp
            <div class="mb-4">
                <a href="{{ $portalBackFallback }}"
                   data-fallback-url="{{ $portalBackFallback }}"
                   id="portal-back-btn"
                   class="js-smart-back inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg text-sm font-semibold text-[#163026] bg-[#EEF3F0] border border-[#C9D8D0] hover:bg-[#DCF0E3] transition-colors"
                   title="Voltar para a tela anterior"
                   aria-label="Voltar para a tela anterior">
                    <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                    <span>Voltar</span>
                </a>
            </div>
        @endif
        @if (!$isAuthPage)
            @if (session('status'))
                <div class="mb-6 portal-alert portal-alert--success portal-fade-in" role="status">
                    <i class="fas fa-check-circle text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                    <span class="font-medium">{{ session('status') }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-6 portal-alert portal-alert--danger portal-fade-in" role="alert">
                    <i class="fas fa-exclamation-circle text-lg mt-0.5 shrink-0" aria-hidden="true"></i>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif

        @yield('content')
    </main>

    {{-- Footer Desktop --}}
    @if (!$isAuthPage)
    <footer class="portal-footer hidden md:block">
        <div class="max-w-[1200px] mx-auto px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm">
            <div class="flex items-center flex-wrap gap-x-5 gap-y-2">
                <a href="{{ route('home') }}">Site Institucional</a>
                <a href="{{ route('portal.dashboard') }}">Início</a>
                <a href="{{ route('portal.store.index') }}">Loja Online</a>
                <a href="{{ route('portal.account.show') }}">Minha Conta</a>
                <a href="{{ route('portal.preferences.edit') }}">Privacidade e Notificações</a>
                <a href="{{ route('portal.docs.index') }}">Manual do Tutor</a>
                <a href="{{ route('pwa.install') }}">Instalar App</a>
            </div>
            <p class="text-xs text-[#FAF8F4]/75">&copy; {{ date('Y') }} {{ $clinicName }}. Todos os direitos reservados.</p>
        </div>
    </footer>
    @endif

    {{-- Bottom Navigation Mobile (PWA) --}}
    @if($portalTutor)
    @php
        $mobileNav = [
            ['route' => 'portal.dashboard', 'prefix' => 'portal.dashboard', 'icon' => 'fa-house', 'label' => 'Início'],
            ['route' => 'portal.pets.index', 'prefix' => 'portal.pets', 'icon' => 'fa-paw', 'label' => 'Pets'],
            ['route' => 'portal.appointments.index', 'prefix' => 'portal.appointments', 'icon' => 'fa-calendar-check', 'label' => 'Consultas'],
            ['route' => 'portal.store.index', 'prefix' => 'portal.store', 'icon' => 'fa-store', 'label' => 'Loja'],
            ['route' => 'portal.account.show', 'prefix' => 'portal.account', 'icon' => 'fa-user-shield', 'label' => 'Conta'],
        ];
    @endphp
    <nav class="portal-bottom-nav" aria-label="Navegação inferior">
        @foreach($mobileNav as $item)
            @php
                if ($item['prefix'] === 'portal.store') {
                    $isActive = str_starts_with($currentRoute, 'portal.store') || str_starts_with($currentRoute, 'portal.cart') || str_starts_with($currentRoute, 'portal.orders');
                } elseif ($item['prefix'] === 'portal.account') {
                    $isActive = str_starts_with($currentRoute, 'portal.account') || str_starts_with($currentRoute, 'portal.preferences') || str_starts_with($currentRoute, 'portal.docs');
                } else {
                    $isActive = str_starts_with($currentRoute, $item['prefix']);
                }
            @endphp
            <a href="{{ route($item['route']) }}" class="{{ $isActive ? 'active' : '' }}" @if($isActive) aria-current="page" @endif>
                <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
    @endif

    <script>
        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (!form || form.dataset.noLoading === 'true') return;
            const btn = form.querySelector('button[type="submit"][data-loading-text]');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            const text = btn.getAttribute('data-loading-text') || 'Processando...';
            btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> ' + text;
        });
    </script>
    <script src="{{ asset('js/smart-back.js') }}?v={{ filemtime(public_path('js/smart-back.js')) }}" defer></script>
    <script src="{{ asset('js/pwa.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
