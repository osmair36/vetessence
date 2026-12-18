@extends('layouts.public', ['title' => 'Loja Virtual'])

@push('styles')
<link rel="preload" as="image" type="image/webp" href="{{ asset('img/editorial/store-editorial.webp') }}" fetchpriority="high">
<style>
    .store-hero { padding: 28px 0 24px; }
    .store-banner {
        background: var(--ab-sand-100); border: 1px solid var(--ab-sand-200);
        border-radius: var(--ab-radius-xl); padding: 24px;
        display: grid; grid-template-columns: 1fr; gap: 24px; align-items: center;
    }
    .store-banner > *, .store-toolbar > *, .products-grid > * { min-width: 0; }
    .store-search-row { display: flex; flex-wrap: wrap; gap: 8px; min-width: 0; }
    .store-search-row .ab-input { min-width: 0; flex: 1 1 180px; }
    @media (min-width: 900px) { .store-banner { grid-template-columns: 1.25fr 0.85fr; padding: 36px 40px; } }
    .store-banner-title { font-size: clamp(1.65rem, 3.2vw, 2.5rem); margin: 12px 0 10px; color: var(--ab-forest-900); line-height: 1.15; min-height: 2.3em; }
    .store-banner-img { border-radius: 18px; overflow: hidden; aspect-ratio: 4 / 3; border: 1px solid var(--ab-sand-200); background: var(--ab-sand-200); }
    .store-banner-img picture { display: block; width: 100%; height: 100%; }
    .store-banner-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .store-toolbar { display: grid; grid-template-columns: 1fr; gap: 14px; margin: 24px 0 18px; }
    @media (min-width: 768px) { .store-toolbar { grid-template-columns: 1fr auto; align-items: center; } }
    .products-grid { display: grid; grid-template-columns: 1fr; gap: 18px; margin-top: 20px; }
    @media (min-width: 600px) { .products-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 1024px) { .products-grid { grid-template-columns: repeat(3, 1fr); } }
    .prod-card { display: flex; flex-direction: column; overflow: hidden; }
    .prod-thumb { position: relative; aspect-ratio: 4 / 3; background: var(--ab-sand-100); overflow: hidden; display: block; }
    .prod-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .prod-thumb-fallback { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; color: var(--ab-forest-700); background: var(--ab-sage-100); padding: 20px; text-align: center; }
    .prod-tag { position: absolute; top: 12px; left: 12px; }
    .prod-body { padding: 18px 20px 20px; display: flex; flex-direction: column; flex: 1; }
    .prod-cat { font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.06em; font-weight: 700; color: var(--ab-sage-500); margin-bottom: 4px; }
    .prod-title { margin: 0 0 6px; font-size: 16px; font-weight: 600; color: var(--ab-forest-900); }
    .prod-desc { margin: 0 0 16px; font-size: 13.5px; color: var(--ab-ink-500); line-height: 1.5; flex: 1; }
    .prod-footer { display: flex; align-items: flex-end; justify-content: space-between; gap: 10px; padding-top: 14px; border-top: 1px solid var(--ab-sand-100); }
    .prod-price { font-family: var(--ab-font-display); font-size: 22px; color: var(--ab-forest-900); line-height: 1.1; }
</style>
@endpush

@section('content')
<div class="ab-container">
    <section class="store-hero">
        <div class="store-banner">
            <div>
                <span class="ab-eyebrow">Catálogo Público Integrado</span>
                <h1 class="font-display store-banner-title">
                    Farmácia, nutrição curada e serviços online
                </h1>
                <p style="margin: 0 0 18px; color: var(--ab-ink-500); font-size: 15px;">
                    Consulte produtos e serviços disponíveis em estoque real. Monte seu carrinho como visitante e identifique-se via <strong>WhatsApp OTP</strong> ao finalizar com PIX.
                </p>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    @if(!empty($storeConfig['pickup_enabled']))
                        <span class="ab-badge ab-badge-success">Retirada Grátis na Clínica</span>
                    @endif
                    @if(!empty($storeConfig['delivery_enabled']))
                        <span class="ab-badge ab-badge-sand">Entrega Local · Taxa fixa R$ {{ number_format((float) ($storeConfig['delivery_fee'] ?? 0), 2, ',', '.') }}</span>
                    @endif
                    <span class="ab-badge ab-badge-info">PIX Dinâmico · Preços validados no servidor</span>
                </div>
            </div>
            <div class="store-banner-img">
                <picture>
                    <source srcset="{{ asset('img/editorial/store-editorial.webp') }}" type="image/webp">
                    <img src="{{ asset('img/editorial/store-editorial.jpg') }}" alt="Catálogo da Loja Virtual" width="1152" height="864" fetchpriority="high" decoding="async">
                </picture>
            </div>
        </div>
    </section>

    <section aria-label="Busca e filtros do catálogo">
        <form method="GET" action="{{ route('public.store.index') }}" class="store-toolbar">
            <div class="store-search-row">
                <input type="hidden" name="aba" value="{{ $tab }}">
                @if($categoryId)
                    <input type="hidden" name="categoria" value="{{ $categoryId }}">
                @endif
                <input class="ab-input" type="search" name="q" value="{{ $search }}" aria-label="Buscar produtos e serviços no catálogo" placeholder="Buscar rações, medicamentos, higiene ou serviços...">
                <button type="submit" class="ab-btn ab-btn-primary">Buscar</button>
                @if($search || $categoryId)
                    <a href="{{ route('public.store.index', ['aba' => $tab]) }}" class="ab-btn ab-btn-secondary">Limpar</a>
                @endif
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <a href="{{ $tutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-btn ab-btn-primary ab-btn-sm">
                    Ver Carrinho ({{ $cartCount }})
                </a>
            </div>
        </form>

        <nav class="ab-chip-row" aria-label="Filtrar por tipo de item" style="margin-bottom: 12px;">
            <a href="{{ route('public.store.index', array_filter(['q' => $search, 'categoria' => $categoryId, 'aba' => 'todos'])) }}" class="ab-chip {{ $tab === 'todos' ? 'active' : '' }}" @if($tab === 'todos') aria-current="page" @endif>Todos ({{ $products->count() + $services->count() }})</a>
            <a href="{{ route('public.store.index', array_filter(['q' => $search, 'categoria' => $categoryId, 'aba' => 'produtos'])) }}" class="ab-chip {{ $tab === 'produtos' ? 'active' : '' }}" @if($tab === 'produtos') aria-current="page" @endif>Produtos ({{ $products->count() }})</a>
            <a href="{{ route('public.store.index', array_filter(['q' => $search, 'categoria' => $categoryId, 'aba' => 'servicos'])) }}" class="ab-chip {{ $tab === 'servicos' ? 'active' : '' }}" @if($tab === 'servicos') aria-current="page" @endif>Serviços ({{ $services->count() }})</a>
        </nav>

        @if(!empty($categories))
            <nav class="ab-chip-row" aria-label="Filtrar por categoria">
                <a href="{{ route('public.store.index', array_filter(['q' => $search, 'aba' => $tab])) }}" class="ab-chip {{ !$categoryId ? 'active' : '' }}" @if(!$categoryId) aria-current="page" @endif>Todas as categorias</a>
                @foreach($categories as $catId => $catName)
                    <a href="{{ route('public.store.index', array_filter(['q' => $search, 'aba' => $tab, 'categoria' => $catId])) }}" class="ab-chip {{ (int) $categoryId === (int) $catId ? 'active' : '' }}" @if((int) $categoryId === (int) $catId) aria-current="page" @endif>
                        {{ $catName }}
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    @php
        $showProducts = in_array($tab, ['todos', 'produtos'], true);
        $showServices = in_array($tab, ['todos', 'servicos'], true);
        $hasAny = ($showProducts && $products->isNotEmpty()) || ($showServices && $services->isNotEmpty());
    @endphp

    @if(!$hasAny)
        <div class="ab-card ab-card-pad" style="text-align: center; padding: 48px 24px; margin-top: 24px;">
            <h2 class="font-display" style="margin: 0 0 8px; font-size: 22px; color: var(--ab-forest-900);">Nenhum item disponível no momento</h2>
            <p style="margin: 0 0 18px; color: var(--ab-ink-500);">Tente alterar os filtros de busca ou volte em breve para conferir novidades do catálogo.</p>
            <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-secondary">Ver catálogo completo</a>
        </div>
    @else
        @if($showProducts && $products->isNotEmpty())
            <section style="margin-top: 28px;">
                <h2 class="font-display" style="font-size: 24px; color: var(--ab-forest-900); margin: 0 0 4px;">Produtos</h2>
                <div class="products-grid">
                    @foreach($products as $prod)
                        <article class="ab-card ab-card-hover prod-card">
                            <a href="{{ route('public.store.product', $prod['id']) }}" class="prod-thumb" tabindex="-1" aria-hidden="true">
                                @if(!empty($prod['image']))
                                    <img src="{{ asset($prod['image']) }}" alt="{{ $prod['name'] }}" width="400" height="300" loading="lazy" decoding="async">
                                @else
                                    <div class="prod-thumb-fallback">
                                        <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
                                        <span style="font-size: 12.5px; font-weight: 600;">{{ $prod['category_name'] }}</span>
                                    </div>
                                @endif
                                <span class="ab-badge ab-badge-success prod-tag">Disponível</span>
                            </a>
                            <div class="prod-body">
                                <div class="prod-cat">{{ $prod['category_name'] }}</div>
                                <h3 class="prod-title">
                                    <a href="{{ route('public.store.product', $prod['id']) }}">{{ $prod['name'] }}</a>
                                </h3>
                                <p class="prod-desc">{{ \Illuminate\Support\Str::limit($prod['description'] ?: 'Produto disponível na farmácia e loja da clínica.', 110) }}</p>
                                <div class="prod-footer">
                                    <div>
                                        <div class="prod-price tabular">R$ {{ number_format($prod['unit_price'], 2, ',', '.') }}</div>
                                        <div style="font-size: 12px; color: var(--ab-ink-500);">
                                            Estoque: {{ rtrim(rtrim(number_format($prod['available_stock'], 3, ',', '.'), '0'), ',') }} {{ $prod['unit'] }}
                                        </div>
                                    </div>
                                    <div style="display: flex; gap: 6px; align-items: center;">
                                        <a href="{{ route('public.store.product', $prod['id']) }}" class="ab-btn ab-btn-secondary ab-btn-sm" aria-label="Ver detalhes de {{ $prod['name'] }}">Ver</a>
                                        <form method="POST" action="{{ route('public.store.cart.add') }}" style="margin: 0;">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $prod['id'] }}">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="ab-btn ab-btn-primary ab-btn-sm" aria-label="Adicionar {{ $prod['name'] }} ao carrinho">+ Carrinho</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if($showServices && $services->isNotEmpty())
            <section style="margin-top: 36px;">
                <h2 class="font-display" style="font-size: 24px; color: var(--ab-forest-900); margin: 0 0 4px;">Serviços &amp; Agendamento Online</h2>
                <p style="margin: 0 0 8px; font-size: 14px; color: var(--ab-ink-500);">Para reservar horários e calcular valores por porte do pet, entre no Portal do Tutor via WhatsApp OTP.</p>
                <div class="products-grid">
                    @foreach($services as $svc)
                        <article class="ab-card ab-card-hover prod-card">
                            <div class="prod-body">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                    <span class="prod-cat" style="margin: 0;">{{ $svc['category_name'] }}</span>
                                    <span class="ab-badge ab-badge-warning">{{ $svc['duration_minutes'] }} min</span>
                                </div>
                                <h3 class="prod-title">{{ $svc['name'] }}</h3>
                                <p class="prod-desc">{{ \Illuminate\Support\Str::limit($svc['description'] ?: 'Serviço agendável online com confirmação imediata após PIX.', 120) }}</p>
                                <div class="prod-footer">
                                    <div>
                                        <div style="font-size: 11.5px; color: var(--ab-ink-500);">{{ $svc['has_tiers'] ? 'A partir de' : 'Valor' }}</div>
                                        <div class="prod-price tabular">R$ {{ number_format($svc['unit_price'], 2, ',', '.') }}</div>
                                    </div>
                                    <a href="{{ route('portal.store.index', ['aba' => 'servicos']) }}" class="ab-btn ab-btn-primary ab-btn-sm">
                                        Agendar no Portal
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>
@endsection
