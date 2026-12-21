@extends('portal.layouts.app', ['title' => 'Loja Online'])

@section('content')
<x-portal.page-header
    kicker="Boutique & Bem-Estar"
    title="Loja e Serviços Online"
    subtitle="Adicione produtos e serviços ao carrinho e pague facilmente por PIX."
    icon="fa-store"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        <a href="{{ route('portal.orders.index') }}" class="portal-btn portal-btn-outline text-sm">
            <i class="fas fa-box" aria-hidden="true"></i>
            <span>Meus Pedidos</span>
        </a>
        <a href="{{ route('portal.cart.index') }}" class="portal-btn portal-btn-accent text-sm">
            <i class="fas fa-shopping-bag" aria-hidden="true"></i>
            <span>Carrinho</span>
            @if($cartCount > 0)
                <span class="px-2 py-0.5 rounded-full bg-white text-[#9D4F30] text-xs font-bold portal-tabular">{{ $cartCount }}</span>
            @endif
        </a>
    </x-slot:actions>
</x-portal.page-header>

<section class="portal-card p-5 mb-6 portal-fade-in" aria-label="Buscar na loja">
    <form method="GET" action="{{ route('portal.store.index') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3">
        <label for="store-search-input" class="sr-only">Buscar produto ou serviço</label>
        <input id="store-search-input" type="text" name="q" value="{{ $search }}" placeholder="Buscar produto ou serviço..."
               class="portal-input sm:col-span-2 min-h-[44px]">

        @if($pets->isNotEmpty())
            <label for="store-pet-select" class="sr-only">Selecionar pet para preços e serviços</label>
            <select id="store-pet-select" name="pet_id" class="portal-input min-h-[44px]" onchange="this.form.submit()">
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ $selectedPet && $selectedPet->id === $p->id ? 'selected' : '' }}>
                        Pet: {{ $p->name }}
                    </option>
                @endforeach
            </select>
        @endif

        <button type="submit" class="portal-btn portal-btn-primary text-sm">
            <i class="fas fa-search" aria-hidden="true"></i>
            <span>Buscar</span>
        </button>
    </form>
</section>

@if($products->isNotEmpty())
    <h2 class="portal-kicker mb-3.5">
        <i class="fas fa-box-open" aria-hidden="true"></i>
        Produtos Disponíveis ({{ $products->count() }})
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
        @foreach($products as $prod)
            <article class="portal-card portal-card--interactive p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <x-portal.status-badge tone="neutral">{{ $prod['category_name'] }}</x-portal.status-badge>
                        <span class="text-xs font-semibold text-[#1E4D3B] portal-tabular">
                            Estoque: {{ rtrim(rtrim(number_format($prod['available_stock'], 3, ',', '.'), '0'), ',') }} {{ $prod['unit'] }}
                        </span>
                    </div>
                    <h3 class="portal-display text-lg font-semibold text-[#163026] mt-3">{{ $prod['name'] }}</h3>
                    @if(!empty($prod['description']))
                        <p class="text-xs text-[#5C6760] mt-1.5 line-clamp-2 leading-relaxed">{{ $prod['description'] }}</p>
                    @endif
                    <p class="portal-display text-2xl font-semibold text-[#163026] mt-3 portal-tabular">
                        R$ {{ number_format($prod['unit_price'], 2, ',', '.') }}
                    </p>
                </div>

                <form method="POST" action="{{ route('portal.cart.add') }}" class="mt-4 pt-3.5 border-t border-[#E4DCCE] flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="item_type" value="product">
                    <input type="hidden" name="product_id" value="{{ $prod['id'] }}">
                    <label for="qty-prod-{{ $prod['id'] }}" class="sr-only">Quantidade de {{ $prod['name'] }}</label>
                    <input id="qty-prod-{{ $prod['id'] }}" type="number" name="quantity" value="1" min="1" max="{{ (int) max(1, floor($prod['available_stock'])) }}"
                           class="portal-input w-20 text-center min-h-[44px] px-2">
                    <button type="submit" class="portal-btn portal-btn-primary flex-1 text-xs min-h-[44px]">
                        <i class="fas fa-cart-plus" aria-hidden="true"></i>
                        <span>Adicionar</span>
                    </button>
                </form>
            </article>
        @endforeach
    </div>
@endif

@if($services->isNotEmpty())
    <h2 class="portal-kicker mb-3.5">
        <i class="fas fa-cut" aria-hidden="true"></i>
        Serviços com Agendamento ({{ $services->count() }})
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach($services as $svc)
            <article class="portal-card p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <x-portal.status-badge tone="info">{{ $svc['category_name'] }}</x-portal.status-badge>
                        <span class="text-xs font-semibold text-[#5C6760] portal-tabular">{{ $svc['duration_minutes'] }} min</span>
                    </div>
                    <h3 class="portal-display text-lg font-semibold text-[#163026] mt-3">{{ $svc['name'] }}</h3>
                    @if(!empty($svc['description']))
                        <p class="text-xs text-[#5C6760] mt-1.5 leading-relaxed">{{ $svc['description'] }}</p>
                    @endif
                    <p class="portal-display text-2xl font-semibold text-[#163026] mt-3 portal-tabular">
                        R$ {{ number_format($svc['unit_price'], 2, ',', '.') }}
                    </p>
                </div>

                @if($selectedPet && $branches->isNotEmpty())
                    <form method="POST" action="{{ route('portal.cart.add') }}" class="mt-4 pt-3.5 border-t border-[#E4DCCE] space-y-2.5 service-booking-form"
                          data-service-id="{{ $svc['id'] }}" data-branch-id="{{ $branches->first()->id }}">
                        @csrf
                        <input type="hidden" name="item_type" value="service">
                        <input type="hidden" name="service_id" value="{{ $svc['id'] }}">
                        <input type="hidden" name="pet_id" value="{{ $selectedPet->id }}">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="scheduled_date" required min="{{ today()->toDateString() }}"
                                   class="portal-input text-xs min-h-[44px] px-2.5 svc-date" aria-label="Data para {{ $svc['name'] }}">
                            <select name="scheduled_time" required class="portal-input text-xs min-h-[44px] px-2.5 svc-time" aria-label="Horário para {{ $svc['name'] }}">
                                <option value="">Data primeiro</option>
                            </select>
                        </div>
                        <button type="submit" class="portal-btn portal-btn-primary w-full text-xs min-h-[44px]">
                            <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                            <span>Agendar e Adicionar ao Carrinho</span>
                        </button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
@endif

@if($products->isEmpty() && $services->isEmpty())
    <x-portal.empty-state
        icon="fa-store-slash"
        title="Nenhum item disponível no momento"
        description="Nenhum produto ou serviço disponível na loja online no momento."
    />
@endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('.service-booking-form').forEach(function (form) {
    const dateEl = form.querySelector('.svc-date');
    const timeEl = form.querySelector('.svc-time');
    const serviceId = form.getAttribute('data-service-id');
    const branchId = form.getAttribute('data-branch-id');
    let timer = null;
    let ctrl = null;

    dateEl.addEventListener('change', function () {
        const val = (dateEl.value || '').trim();
        clearTimeout(timer);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) return;

        timer = setTimeout(async function () {
            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            timeEl.innerHTML = '<option value="">Carregando...</option>';
            try {
                const params = new URLSearchParams({ service_id: serviceId, branch_id: branchId, date: val });
                const res = await fetch(`{{ route('portal.store.slots') }}?${params}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: ctrl.signal
                });
                const data = await res.json();
                if (!res.ok || !data.slots || data.slots.length === 0) {
                    timeEl.innerHTML = '<option value="">Sem horários</option>';
                    return;
                }
                timeEl.innerHTML = '<option value="">Horário...</option>';
                data.slots.forEach(function (s) {
                    const opt = document.createElement('option');
                    opt.value = s.time;
                    opt.textContent = s.label || s.time;
                    timeEl.appendChild(opt);
                });
            } catch (e) {
                if (e && e.name === 'AbortError') return;
                timeEl.innerHTML = '<option value="">Erro</option>';
            }
        }, 250);
    });
});
</script>
@endpush
