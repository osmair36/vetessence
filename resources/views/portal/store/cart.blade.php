@extends('portal.layouts.app', ['title' => 'Meu Carrinho'])

@section('content')
@php
    $deliveryEnabled = (bool) ($config['delivery_enabled'] ?? false);
    $pickupEnabled = (bool) ($config['pickup_enabled'] ?? true);
    $deliveryFee = (float) ($config['delivery_fee'] ?? 0);
@endphp

<x-portal.page-header
    kicker="Checkout Seguro"
    title="Meu Carrinho"
    subtitle="Revise seus produtos e serviços agendados antes de concluir o pedido por PIX."
    icon="fa-shopping-bag"
    :back-url="route('portal.store.index')"
    back-label="Continuar comprando"
/>

@if(empty($summary['items']))
    <x-portal.empty-state
        icon="fa-shopping-basket"
        title="Seu carrinho está vazio"
        description="Adicione produtos ou agende serviços para finalizar seu pedido com pagamento PIX."
        :action-url="route('portal.store.index')"
        action-label="Explorar Loja Online"
        action-icon="fa-store"
    />
@else
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-3.5">
            @foreach($summary['items'] as $item)
                <article class="portal-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 {{ $item['issue'] ? 'border-[#F3CACA] bg-[#FBEAEA]/40' : '' }}">
                    <div class="min-w-0">
                        <x-portal.status-badge :tone="$item['item_type'] === 'product' ? 'neutral' : 'info'">
                            {{ $item['item_type'] === 'product' ? 'Produto' : 'Serviço' }}
                        </x-portal.status-badge>
                        <h2 class="portal-display text-lg font-semibold text-[#163026] mt-2">{{ $item['name'] }}</h2>
                        @if($item['item_type'] === 'service')
                            <p class="text-xs text-[#5C6760] mt-1 portal-tabular">
                                Pet: <strong class="text-[#163026]">{{ $item['pet_name'] ?? '-' }}</strong> &middot;
                                {{ $item['scheduled_date'] ?? '-' }} às {{ $item['scheduled_time'] ?? '-' }}
                            </p>
                        @endif
                        <p class="text-xs text-[#5C6760] mt-1 portal-tabular">
                            Unitário: R$ {{ number_format($item['unit_price'], 2, ',', '.') }} &middot;
                            <strong class="text-[#163026]">Subtotal: R$ {{ number_format($item['subtotal'], 2, ',', '.') }}</strong>
                        </p>
                        @if($item['issue'])
                            <p class="text-xs font-bold text-[#9B2C2C] mt-1.5">
                                <i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>{{ $item['issue'] }}
                            </p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        @if($item['item_type'] === 'product')
                            <form method="POST" action="{{ route('portal.cart.update', $item['id']) }}" class="flex items-center gap-1.5 m-0">
                                @csrf
                                @method('PATCH')
                                <label for="cart-qty-{{ $item['id'] }}" class="sr-only">Quantidade</label>
                                <input id="cart-qty-{{ $item['id'] }}" type="number" name="quantity" value="{{ (float) $item['quantity'] }}" min="1" step="1"
                                       class="portal-input w-16 min-h-[44px] px-2 py-1 text-sm text-center portal-tabular">
                                <button type="submit" class="portal-btn portal-btn-outline text-xs px-3 min-h-[44px]" aria-label="Atualizar quantidade de {{ $item['name'] }}">OK</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('portal.cart.remove', $item['id']) }}" class="m-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="inline-flex items-center justify-center w-[44px] h-[44px] rounded-xl border border-[#F3CACA] bg-[#FBEAEA] text-[#9B2C2C] hover:bg-[#9B2C2C] hover:text-white transition"
                                    title="Remover"
                                    aria-label="Remover {{ $item['name'] }} do carrinho">
                                <i class="fas fa-trash text-xs" aria-hidden="true"></i>
                            </button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        <aside class="portal-card p-5 sm:p-6 h-fit lg:sticky lg:top-24" aria-label="Resumo e finalização">
            <h2 class="portal-section-title">
                <i class="fas fa-receipt" aria-hidden="true"></i>
                Finalizar Pedido
            </h2>

            <form method="POST" action="{{ route('portal.checkout.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label class="portal-label" for="branch_id">Unidade *</label>
                    <select name="branch_id" id="branch_id" required
                            @error('branch_id') aria-invalid="true" aria-describedby="branch_id-error" @enderror
                            class="portal-input text-sm @error('branch_id') border-[#9B2C2C] @enderror">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" {{ (int) old('branch_id', $defaultBranchId) === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id')<p id="branch_id-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="portal-label" for="fulfillment_type">Recebimento *</label>
                    <select name="fulfillment_type" id="fulfillment_type" required
                            @error('fulfillment_type') aria-invalid="true" aria-describedby="fulfillment_type-error" @enderror
                            class="portal-input text-sm @error('fulfillment_type') border-[#9B2C2C] @enderror"
                            onchange="document.getElementById('deliveryFields').classList.toggle('hidden', this.value !== 'delivery')">
                        @if($pickupEnabled)
                            <option value="pickup" {{ old('fulfillment_type', $fulfillment) === 'pickup' ? 'selected' : '' }}>Retirar na clínica (Grátis)</option>
                        @endif
                        @if($deliveryEnabled && $summary['has_products'])
                            <option value="delivery" {{ old('fulfillment_type', $fulfillment) === 'delivery' ? 'selected' : '' }}>
                                Entrega (Taxa fixa: R$ {{ number_format($deliveryFee, 2, ',', '.') }} — sujeito a conferência)
                            </option>
                        @endif
                    </select>
                    @error('fulfillment_type')<p id="fulfillment_type-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>

                <div id="deliveryFields" class="{{ old('fulfillment_type', $fulfillment) === 'delivery' ? '' : 'hidden' }} space-y-3">
                    <div>
                        <label class="portal-label" for="delivery_address">Endereço de Entrega *</label>
                        <textarea name="delivery_address" id="delivery_address" rows="2" autocomplete="street-address"
                                  @error('delivery_address') aria-invalid="true" aria-describedby="delivery_address-error" @enderror
                                  class="portal-input text-sm min-h-[76px] @error('delivery_address') border-[#9B2C2C] @enderror"
                                  placeholder="Rua, número, bairro, cidade, CEP...">{{ old('delivery_address', $savedAddress) }}</textarea>
                        @error('delivery_address')<p id="delivery_address-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div class="portal-alert portal-alert--warning text-xs py-2.5 px-3">
                        <i class="fas fa-info-circle mt-0.5 shrink-0" aria-hidden="true"></i>
                        <span>Pedidos com entrega passam por conferência rápida de área pela equipe antes da liberação do PIX.</span>
                    </div>
                </div>

                <div>
                    <label class="portal-label" for="notes">Observações</label>
                    <textarea name="notes" id="notes" rows="2" class="portal-input text-sm min-h-[72px]"
                              placeholder="Opcional...">{{ old('notes') }}</textarea>
                </div>

                <div class="pt-4 border-t border-[#E4DCCE] space-y-2 text-sm portal-tabular">
                    <div class="flex justify-between text-[#5C6760]">
                        <span>Subtotal</span>
                        <span>R$ {{ number_format($summary['subtotal'], 2, ',', '.') }}</span>
                    </div>
                    @if($summary['delivery_fee'] > 0)
                        <div class="flex justify-between text-[#5C6760]">
                            <span>Taxa de entrega</span>
                            <span>R$ {{ number_format($summary['delivery_fee'], 2, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between items-baseline text-lg font-bold text-[#163026] pt-2.5 border-t border-[#E4DCCE]">
                        <span>Total estimado</span>
                        <span class="portal-display text-2xl">R$ {{ number_format($summary['total'], 2, ',', '.') }}</span>
                    </div>
                </div>

                <button type="submit" {{ $summary['has_unavailable'] ? 'disabled' : '' }}
                        class="portal-btn portal-btn-primary w-full py-3.5 text-sm shadow-sm"
                        data-loading-text="Concluindo pedido...">
                    <i class="fas fa-qrcode" aria-hidden="true"></i>
                    <span>Concluir Pedido e Gerar PIX</span>
                </button>
            </form>
        </aside>
    </div>
@endif
@endsection
