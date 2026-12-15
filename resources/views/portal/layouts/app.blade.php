<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Portal do Tutor' }} - {{ branding('clinic_name', 'Amigo Bicho') }}</title>
    <link rel="icon" type="image/x-icon" href="{{ branding_favicon_url() }}">
    <style>{!! branding_css_vars() !!}</style>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
    @stack('styles')
</head>
<body class="bg-gray-50 font-sans antialiased">
    @php
        $logoUrl = branding_logo_url();
        $hasLogo = (bool) $logoUrl;
        $showName = branding('show_clinic_name', '0') === '1';
        $currentRoute = request()->route() ? (string) request()->route()->getName() : '';
        $portalTutor = Auth::guard('tutor')->user();
        $portalUnreadNotifs = 0;
        $portalCartCount = 0;

        if ($portalTutor) {
            $portalUnreadNotifs = app(\App\Services\Portal\PortalNotificationService::class)->unreadCount($portalTutor);
            if (\Illuminate\Support\Facades\Schema::hasTable('portal_cart_items')) {
                $portalCartCount = (int) \App\Models\PortalCartItem::where('tutor_id', $portalTutor->id)->sum('quantity');
            }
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

    {{-- Navbar --}}
    <nav class="bg-white shadow-sm border-b border-gray-200 sticky top-0 z-50" aria-label="Navegação principal">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 sm:h-20 items-center gap-4">
                <div class="flex items-center gap-6">
                    <a href="{{ route('portal.dashboard') }}" class="flex items-center gap-3 text-xl font-bold shrink-0" style="color: var(--brand-primary, #455e36)">
                        @if($hasLogo)
                            <img src="{{ $logoUrl }}" alt="{{ branding('clinic_name', 'Amigo Bicho') }}" style="max-height: 40px; max-width: 120px; object-fit: contain;">
                        @else
                            <i class="fas fa-paw" style="color: var(--brand-primary, #455e36); font-size: 1.75rem;"></i>
                        @endif
                        @if($showName)
                            <span class="text-gray-800 hidden sm:inline">{{ branding('clinic_name', 'Amigo Bicho') }}</span>
                        @endif
                    </a>

                    @if($portalTutor)
                        <div class="hidden md:flex items-center gap-1">
                            @foreach($desktopNav as $item)
                                @php
                                    $active = $item['prefix'] === 'portal.documents'
                                        ? (str_starts_with($currentRoute, 'portal.documents') || str_starts_with($currentRoute, 'portal.exams') || str_starts_with($currentRoute, 'portal.prescriptions') || str_starts_with($currentRoute, 'portal.medical-records') || str_starts_with($currentRoute, 'portal.vaccinations'))
                                        : str_starts_with($currentRoute, $item['prefix']);
                                @endphp
                                <a href="{{ route($item['route']) }}"
                                   @if($active) aria-current="page" @endif
                                   class="px-3 py-2 rounded-xl text-sm font-semibold inline-flex items-center gap-2 transition {{ $active ? 'bg-green-50 text-green-900' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                                    <i class="fas {{ $item['icon'] }} text-xs"></i>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if($portalTutor)
                <div class="flex items-center gap-1.5 sm:gap-2">
                    @if($portalCartCount > 0)
                        <a href="{{ route('portal.cart.index') }}"
                           class="relative touch-target-sm inline-flex items-center justify-center w-10 h-10 rounded-full text-gray-600 hover:bg-gray-100 transition"
                           title="Carrinho" aria-label="Abrir carrinho com {{ $portalCartCount }} itens">
                            <i class="fas fa-shopping-cart text-base"></i>
                            <span class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-emerald-600 text-white text-[10px] font-bold flex items-center justify-center">
                                {{ $portalCartCount > 99 ? '99+' : $portalCartCount }}
                            </span>
                        </a>
                    @endif

                    <a href="{{ route('portal.notifications.index') }}"
                       class="relative touch-target-sm inline-flex items-center justify-center w-10 h-10 rounded-full text-gray-600 hover:bg-gray-100 transition"
                       title="Notificações" aria-label="Notificações{{ $portalUnreadNotifs > 0 ? ' (' . $portalUnreadNotifs . ' não lidas)' : '' }}">
                        <i class="fas fa-bell text-lg"></i>
                        @if($portalUnreadNotifs > 0)
                            <span class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center">
                                {{ $portalUnreadNotifs > 99 ? '99+' : $portalUnreadNotifs }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ route('portal.account.show') }}"
                       class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium transition {{ str_starts_with($currentRoute, 'portal.account') || str_starts_with($currentRoute, 'portal.preferences') ? 'bg-green-50 text-green-900' : 'text-gray-600 hover:bg-gray-100' }}"
                       title="Minha Conta e Segurança" aria-label="Minha Conta e Segurança">
                        <i class="fas fa-user-circle text-lg"></i>
                        <span class="hidden sm:inline max-w-[140px] truncate">{{ $portalTutor->name }}</span>
                    </a>

                    <form method="POST" action="{{ route('portal.logout') }}" class="m-0">
                        @csrf
                        <button type="submit"
                                class="touch-target inline-flex items-center gap-2 text-sm text-gray-500 hover:text-red-600 hover:bg-red-50 px-3 py-2 rounded-xl transition"
                                aria-label="Sair do Portal">
                            <i class="fas fa-sign-out-alt"></i>
                            <span class="hidden lg:inline">Sair</span>
                        </button>
                    </form>
                </div>
                @endif
            </div>
        </div>
    </nav>

    {{-- Main content --}}
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 portal-has-bottom-nav">
        @if (session('status'))
            <div class="mb-6 flex items-center gap-3 bg-green-50 border border-green-200 text-green-700 px-5 py-4 rounded-xl text-base" role="status">
                <i class="fas fa-check-circle text-xl shrink-0"></i>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 bg-red-50 border border-red-200 text-red-700 px-5 py-4 rounded-xl text-base" role="alert">
                <div class="flex items-start gap-3">
                    <i class="fas fa-exclamation-circle text-xl mt-0.5 shrink-0"></i>
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- Footer --}}
    <footer class="bg-white border-t border-gray-200 py-6 mt-8 hidden md:block">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm text-gray-500">
            <div class="flex items-center flex-wrap gap-4">
                <a href="{{ route('portal.dashboard') }}" class="hover:text-gray-800 transition">Início</a>
                <span class="text-gray-300">|</span>
                <a href="{{ route('portal.account.show') }}" class="hover:text-gray-800 transition">Minha Conta</a>
                <span class="text-gray-300">|</span>
                <a href="{{ route('portal.preferences.edit') }}" class="hover:text-gray-800 transition">Privacidade e Notificações</a>
                <span class="text-gray-300">|</span>
                <a href="{{ route('portal.docs.index') }}" class="hover:text-gray-800 transition">Manual do Tutor</a>
            </div>
            <p>&copy; {{ date('Y') }} {{ branding('clinic_name', 'Amigo Bicho') }}. Todos os direitos reservados.</p>
        </div>
    </footer>

    {{-- Bottom Navigation (mobile) --}}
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
                <i class="fas {{ $item['icon'] }}"></i>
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
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + text;
        });
    </script>
    @stack('scripts')
</body>
</html>
