@extends('layouts.public', ['title' => 'Meu Carrinho'])

@push('styles')
<style>
    .cart-wrap { padding: 28px 0 56px; }
    .cart-grid { display: grid; grid-template-columns: 1fr; gap: 24px; align-items: start; }
    @media (min-width: 920px) { .cart-grid { grid-template-columns: 1.35fr 0.85fr; } }
    .cart-row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 14px; padding: 18px 20px; align-items: center; }
    .fulfill-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px; }
    .fulfill-link {
        display: block; padding: 12px; border-radius: 14px;
        border: 1.5px solid var(--ab-sand-200); background: var(--ab-cream-50);
        text-align: left; font-size: 13px;
    }
    .fulfill-link.active { border-color: var(--ab-forest-700); background: var(--ab-sage-100); }
</style>
@endpush

@section('content')
<div class="ab-container cart-wrap">
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 14px; margin-bottom: 24px;">
        <div>
            <span class="ab-eyebrow">Carrinho da Loja Pública</span>
            <h1 class="font-display" style="margin: 6px 0 4px; font-size: clamp(1.7rem, 3vw, 2.3rem); color: var(--ab-forest-900);">Seu Carrinho</h1>
            <p style="margin: 0; font-size: 14.5px; color: var(--ab-ink-500);">Preços e estoques conferidos em tempo real no servidor. Seus itens serão preservados ao entrar com WhatsApp OTP.</p>
        </div>
        <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-secondary ab-btn-sm">&larr; Continuar comprando</a>
    </div>

    @if(empty($summary['items']))
        <div class="ab-card ab-card-pad" style="text-align: center; padding: 52px 24px;">
            <h2 class="font-display" style="margin: 0 0 8px; font-size: 22px; color: var(--ab-forest-900);">Seu carrinho está vazio</h2>
            <p style="margin: 0 0 20px; color: var(--ab-ink-500);">Explore nossa farmácia veterinária, nutrição e serviços disponíveis online.</p>
            <a href="{{ route('public.store.index') }}" class="ab-btn ab-btn-primary ab-btn-lg">Explorar Catálogo</a>
        </div>
    @else
        <div class="cart-grid">
            <div style="display: grid; gap: 14px;">
                @foreach($summary['items'] as $item)
                    <article class="ab-card cart-row">
                        <div style="flex: 1; min-width: 220px;">
                            <div style="font-size: 11.5px; font-weight: 700; text-transform: uppercase; color: var(--ab-sage-500);">{{ $item['category_name'] }}</div>
                            <h2 style="margin: 2px 0 4px; font-size: 16px; color: var(--ab-forest-900);">
                                <a href="{{ route('public.store.product', $item['product_id']) }}">{{ $item['name'] }}</a>
                            </h2>
                            <div style="font-size: 13px; color: var(--ab-ink-500);">
                                R$ {{ number_format($item['unit_price'], 2, ',', '.') }} / {{ $item['unit'] }}
                            </div>
                            @if($item['unavailable_reason'])
                                <div class="ab-badge ab-badge-danger" style="margin-top: 8px;">{{ $item['unavailable_reason'] }}</div>
                            @endif
                        </div>

                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <form method="POST" action="{{ route('public.store.cart.update', $item['key']) }}" style="display: inline-flex; align-items: center; gap: 6px; margin: 0;">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="modalidade" value="{{ $fulfillment }}">
                                <input type="number" name="quantity" value="{{ (float) $item['quantity'] }}" min="1" max="{{ max(1, (int) floor($item['available_stock'])) }}" step="1" class="ab-input tabular" style="width: 78px; min-height: var(--ab-touch-min); padding: 8px 10px;" aria-label="Quantidade de {{ $item['name'] }}">
                                <button type="submit" class="ab-btn ab-btn-secondary ab-btn-sm">Atualizar</button>
                            </form>

                            <div class="font-display tabular" style="font-size: 19px; color: var(--ab-forest-900); min-width: 96px; text-align: right;">
                                R$ {{ number_format($item['subtotal'], 2, ',', '.') }}
                            </div>

                            <form method="POST" action="{{ route('public.store.cart.remove', $item['key']) }}" style="margin: 0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ab-btn ab-btn-ghost ab-btn-sm" aria-label="Remover {{ $item['name'] }}">Remover</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>

            <aside class="ab-card ab-card-pad">
                <h2 class="font-display" style="margin: 0 0 14px; font-size: 22px; color: var(--ab-forest-900);">Resumo do Pedido</h2>

                <div class="fulfill-grid" role="group" aria-label="Modalidade de recebimento">
                    @if(!empty($storeConfig['pickup_enabled']))
                        <a href="{{ route('public.store.cart', ['modalidade' => 'pickup']) }}" class="fulfill-link {{ $fulfillment === 'pickup' ? 'active' : '' }}" @if($fulfillment === 'pickup') aria-current="true" @endif>
                            <div style="font-weight: 700; color: var(--ab-forest-900);">Retirada na Clínica</div>
                            <div style="font-size: 12px; color: var(--ab-success-text);">Grátis · PIX imediato</div>
                        </a>
                    @endif
                    @if(!empty($storeConfig['delivery_enabled']))
                        <a href="{{ route('public.store.cart', ['modalidade' => 'delivery']) }}" class="fulfill-link {{ $fulfillment === 'delivery' ? 'active' : '' }}" @if($fulfillment === 'delivery') aria-current="true" @endif>
                            <div style="font-weight: 700; color: var(--ab-forest-900);">Entrega Local</div>
                            <div style="font-size: 12px; color: var(--ab-ink-500);">Taxa fixa R$ {{ number_format((float) ($storeConfig['delivery_fee'] ?? 0), 2, ',', '.') }}</div>
                        </a>
                    @endif
                </div>

                <div style="display: grid; gap: 8px; font-size: 14.5px; margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; color: var(--ab-ink-500);">
                        <span>Subtotal</span>
                        <span class="tabular">R$ {{ number_format($summary['subtotal'], 2, ',', '.') }}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; color: var(--ab-ink-500);">
                        <span>Entrega</span>
                        <span class="tabular">{{ $summary['delivery_fee'] > 0 ? 'R$ ' . number_format($summary['delivery_fee'], 2, ',', '.') : 'Grátis' }}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 18px; font-weight: 700; color: var(--ab-forest-900); padding-top: 10px; border-top: 1px solid var(--ab-sand-200);">
                        <span>Total estimado</span>
                        <span class="tabular">R$ {{ number_format($summary['total'], 2, ',', '.') }}</span>
                    </div>
                </div>

                <form method="POST" action="{{ route('public.store.cart.checkout') }}" style="margin: 0;">
                    @csrf
                    <input type="hidden" name="modalidade" value="{{ $fulfillment }}">
                    <button type="submit" class="ab-btn ab-btn-primary ab-btn-lg ab-btn-block" @if($summary['has_unavailable']) disabled @endif>
                        Identificar via WhatsApp OTP &amp; Pagar PIX
                    </button>
                </form>

                <p style="font-size: 12.5px; color: var(--ab-ink-500); text-align: center; margin: 12px 0 0;">
                    Você receberá um código de 6 dígitos no WhatsApp cadastrado (sem senha) e continuará direto para a confirmação PIX.
                </p>
            </aside>
        </div>
    @endif
</div>
@endsection
