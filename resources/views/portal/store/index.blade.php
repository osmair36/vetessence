@extends('portal.layouts.app', ['title' => 'Loja Online'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>
    <div class="flex items-center gap-2.5">
        <a href="{{ route('portal.orders.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50">
            <i class="fas fa-box"></i> Meus Pedidos
        </a>
        <a href="{{ route('portal.cart.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95" style="background: {{ $primary }}">
            <i class="fas fa-shopping-cart"></i>
            <span>Carrinho</span>
            @if($cartCount > 0)
                <span class="px-2 py-0.5 rounded-full bg-white text-xs font-bold" style="color: {{ $primary }}">{{ $cartCount }}</span>
            @endif
        </a>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2.5">
        <i class="fas fa-store" style="color: {{ $primary }}"></i>
        <span>Loja e Serviços Online</span>
    </h1>
    <p class="text-sm text-gray-500 mt-1">Adicione produtos e serviços ao carrinho e pague facilmente por PIX.</p>

    <form method="GET" action="{{ route('portal.store.index') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
        <input type="text" name="q" value="{{ $search }}" placeholder="Buscar produto ou serviço..."
               class="sm:col-span-2 rounded-xl border border-gray-300 px-3.5 py-2 text-sm">

        @if($pets->isNotEmpty())
            <select name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ $selectedPet && $selectedPet->id === $p->id ? 'selected' : '' }}>
                        Pet: {{ $p->name }}
                    </option>
                @endforeach
            </select>
        @endif

        <button type="submit" class="px-4 py-2 rounded-xl text-white text-sm font-semibold" style="background: {{ $primary }}">
            <i class="fas fa-search mr-1"></i> Buscar
        </button>
    </form>
</div>

@if($products->isNotEmpty())
    <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 mb-3 flex items-center gap-2">
        <i class="fas fa-box-open"></i> Produtos Disponíveis ({{ $products->count() }})
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
        @foreach($products as $prod)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <span class="px-2 py-0.5 rounded-full bg-gray-100 text-xs text-gray-600">{{ $prod['category_name'] }}</span>
                        <span class="text-xs text-green-700 font-medium">Estoque: {{ rtrim(rtrim(number_format($prod['available_stock'], 3, ',', '.'), '0'), ',') }} {{ $prod['unit'] }}</span>
                    </div>
                    <h3 class="text-base font-bold text-gray-800 mt-2">{{ $prod['name'] }}</h3>
                    @if(!empty($prod['description']))
                        <p class="text-xs text-gray-500 mt-1 line-clamp-2">{{ $prod['description'] }}</p>
                    @endif
                    <p class="text-xl font-bold mt-3" style="color: {{ $primary }}">
                        R$ {{ number_format($prod['unit_price'], 2, ',', '.') }}
                    </p>
                </div>

                <form method="POST" action="{{ route('portal.cart.add') }}" class="mt-4 pt-3 border-t border-gray-100 flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="item_type" value="product">
                    <input type="hidden" name="product_id" value="{{ $prod['id'] }}">
                    <input type="number" name="quantity" value="1" min="1" max="{{ (int) max(1, floor($prod['available_stock'])) }}"
                           class="w-20 rounded-xl border border-gray-300 px-2.5 py-2 text-sm text-center">
                    <button type="submit" class="flex-1 py-2 px-3 rounded-xl text-white text-xs font-semibold hover:opacity-95" style="background: {{ $primary }}">
                        <i class="fas fa-cart-plus mr-1"></i> Adicionar
                    </button>
                </form>
            </div>
        @endforeach
    </div>
@endif

@if($services->isNotEmpty())
    <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 mb-3 flex items-center gap-2">
        <i class="fas fa-cut"></i> Serviços com Agendamento ({{ $services->count() }})
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        @foreach($services as $svc)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-xs text-blue-700">{{ $svc['category_name'] }}</span>
                        <span class="text-xs text-gray-500">{{ $svc['duration_minutes'] }} min</span>
                    </div>
                    <h3 class="text-base font-bold text-gray-800 mt-2">{{ $svc['name'] }}</h3>
                    @if(!empty($svc['description']))
                        <p class="text-xs text-gray-500 mt-1">{{ $svc['description'] }}</p>
                    @endif
                    <p class="text-xl font-bold mt-2" style="color: {{ $primary }}">
                        R$ {{ number_format($svc['unit_price'], 2, ',', '.') }}
                    </p>
                </div>

                @if($selectedPet && $branches->isNotEmpty())
                    <form method="POST" action="{{ route('portal.cart.add') }}" class="mt-4 pt-3 border-t border-gray-100 space-y-2.5 service-booking-form"
                          data-service-id="{{ $svc['id'] }}" data-branch-id="{{ $branches->first()->id }}">
                        @csrf
                        <input type="hidden" name="item_type" value="service">
                        <input type="hidden" name="service_id" value="{{ $svc['id'] }}">
                        <input type="hidden" name="pet_id" value="{{ $selectedPet->id }}">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="scheduled_date" required min="{{ today()->toDateString() }}"
                                   class="rounded-xl border border-gray-300 px-2.5 py-2 text-xs svc-date">
                            <select name="scheduled_time" required class="rounded-xl border border-gray-300 px-2.5 py-2 text-xs bg-white svc-time">
                                <option value="">Data primeiro</option>
                            </select>
                        </div>
                        <button type="submit" class="w-full py-2 px-3 rounded-xl text-white text-xs font-semibold hover:opacity-95" style="background: {{ $primary }}">
                            <i class="fas fa-calendar-plus mr-1"></i> Agendar e Adicionar ao Carrinho
                        </button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if($products->isEmpty() && $services->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-store-slash text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum produto ou serviço disponível na loja online no momento.</p>
    </div>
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
