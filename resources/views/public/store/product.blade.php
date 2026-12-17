@extends('layouts.public', ['title' => $product->name])

@push('styles')
<style>
    .detail-wrap { padding: 28px 0 48px; }
    .detail-grid { display: grid; grid-template-columns: 1fr; gap: 28px; align-items: start; }
    @media (min-width: 900px) { .detail-grid { grid-template-columns: 1fr 1.1fr; gap: 40px; } }
    .detail-media { border-radius: var(--ab-radius-xl); overflow: hidden; border: 1px solid var(--ab-sand-200); background: var(--ab-sage-100); aspect-ratio: 4 / 3; display: flex; align-items: center; justify-content: center; }
    .detail-media img { width: 100%; height: 100%; object-fit: cover; }
    .related-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin-top: 16px; }
    @media (min-width: 720px) { .related-grid { grid-template-columns: repeat(3, 1fr); } }
</style>
@endpush

@section('content')
<div class="ab-container detail-wrap">
    <nav aria-label="Breadcrumb" style="font-size: 13.5px; color: var(--ab-ink-500); margin-bottom: 20px;">
        <ol style="list-style: none; padding: 0; margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px;">
            <li><a href="{{ route('home') }}" style="color: var(--ab-forest-700); font-weight: 500;">Início</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="{{ route('public.store.index') }}" style="color: var(--ab-forest-700); font-weight: 500;">Loja Virtual</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">{{ $product->name }}</li>
        </ol>
    </nav>

    <div class="detail-grid">
        <div class="detail-media">
            @if(!empty($product->online_image))
                <img src="{{ asset($product->online_image) }}" alt="{{ $product->name }}" width="800" height="600" fetchpriority="high" decoding="async">
            @else
                <div style="text-align: center; padding: 32px; color: var(--ab-forest-700);">
                    <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
                    <div style="margin-top: 8px; font-weight: 600;">{{ $product->category?->name ?? 'Loja Veterinária' }}</div>
                </div>
            @endif
        </div>

        <div class="ab-card ab-card-pad">
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                <span class="ab-badge ab-badge-sand">{{ $product->category?->name ?? 'Produtos' }}</span>
                <span class="ab-badge ab-badge-success ab-badge-dot">Disponível Online</span>
            </div>

            <h1 class="font-display" style="margin: 0 0 10px; font-size: clamp(1.6rem, 3vw, 2.2rem); color: var(--ab-forest-900); line-height: 1.18;">
                {{ $product->name }}
            </h1>

            @if($product->manufacturer)
                <div style="font-size: 13.5px; color: var(--ab-ink-500); margin-bottom: 14px;">
                    Fabricante: <strong>{{ $product->manufacturer }}</strong>
                </div>
            @endif

            <div style="padding: 16px 18px; border-radius: 16px; background: var(--ab-cream-50); border: 1px solid var(--ab-sand-200); margin-bottom: 18px;">
                <div class="font-display tabular" style="font-size: 30px; color: var(--ab-forest-900); line-height: 1.1;">
                    R$ {{ number_format($pricing['unit_price'], 2, ',', '.') }}
                    <span style="font-family: var(--ab-font-sans); font-size: 14px; color: var(--ab-ink-500); font-weight: 500;">/ {{ $pricing['unit'] }}</span>
                </div>
                <div style="font-size: 13px; color: var(--ab-ink-500); margin-top: 6px;">
                    Estoque disponível em tempo real: <strong>{{ rtrim(rtrim(number_format($availableStock, 3, ',', '.'), '0'), ',') }} {{ $pricing['unit'] }}</strong>
                </div>
            </div>

            @if($product->description)
                <div style="font-size: 14.5px; color: var(--ab-ink-600); line-height: 1.65; margin-bottom: 20px;">
                    {{ strip_tags((string) $product->description) }}
                </div>
            @endif

            <form method="POST" action="{{ route('public.store.cart.add') }}" style="display: grid; gap: 14px;">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">

                <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; align-items: end;">
                    <div>
                        <label class="ab-label" for="qty-input">Quantidade</label>
                        <input id="qty-input" class="ab-input tabular" type="number" name="quantity" value="1" min="1" max="{{ (int) floor($availableStock) ?: 1 }}" step="1" required>
                    </div>
                    @if($product->allows_fractional && $product->fractional_sale_price !== null && $product->fractional_sale_price > 0)
                        <div>
                            <label class="ab-label" for="mode-select">Modalidade</label>
                            <select id="mode-select" name="pricing_mode" class="ab-select">
                                <option value="unit">Embalagem fechada — R$ {{ number_format((float) $product->sale_price, 2, ',', '.') }}</option>
                                <option value="fractional">Fracionado ({{ $product->dispensing_unit ?: 'un' }}) — R$ {{ number_format((float) $product->fractional_sale_price, 2, ',', '.') }}</option>
                            </select>
                        </div>
                    @endif
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <button type="submit" class="ab-btn ab-btn-primary ab-btn-lg" style="flex: 1;">
                        Adicionar ao Carrinho
                    </button>
                    <a href="{{ $tutor ? route('portal.cart.index') : route('public.store.cart') }}" class="ab-btn ab-btn-secondary ab-btn-lg">
                        Ver Carrinho ({{ $cartCount }})
                    </a>
                </div>
            </form>

            <div style="margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--ab-sand-100); display: flex; flex-wrap: wrap; gap: 8px; font-size: 12.5px; color: var(--ab-ink-500);">
                @if(!empty($storeConfig['pickup_enabled']))
                    <span class="ab-badge ab-badge-success">Retirada Grátis na Clínica</span>
                @endif
                @if(!empty($storeConfig['delivery_enabled']))
                    <span class="ab-badge ab-badge-sand">Entrega Local · R$ {{ number_format((float) ($storeConfig['delivery_fee'] ?? 0), 2, ',', '.') }}</span>
                @endif
                <span class="ab-badge ab-badge-info">Checkout seguro via WhatsApp OTP + PIX</span>
            </div>
        </div>
    </div>

    @if($relatedProducts->isNotEmpty())
        <section style="margin-top: 48px;">
            <h2 class="font-display" style="font-size: 24px; color: var(--ab-forest-900); margin: 0;">Você também pode precisar</h2>
            <div class="related-grid">
                @foreach($relatedProducts as $rel)
                    <article class="ab-card ab-card-hover ab-card-pad" style="display: flex; flex-direction: column;">
                        <span class="ab-badge ab-badge-sand" style="align-self: flex-start; margin-bottom: 8px;">{{ $rel['category_name'] }}</span>
                        <h3 style="margin: 0 0 8px; font-size: 16px; color: var(--ab-forest-900);">
                            <a href="{{ route('public.store.product', $rel['id']) }}">{{ $rel['name'] }}</a>
                        </h3>
                        <div style="margin-top: auto; padding-top: 12px; display: flex; justify-content: space-between; align-items: center;">
                            <strong class="font-display tabular" style="font-size: 19px; color: var(--ab-forest-900);">R$ {{ number_format($rel['unit_price'], 2, ',', '.') }}</strong>
                            <a href="{{ route('public.store.product', $rel['id']) }}" class="ab-btn ab-btn-secondary ab-btn-sm" aria-label="Ver detalhes de {{ $rel['name'] }}">Ver</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
