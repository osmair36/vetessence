@extends('portal.layouts.app', ['title' => 'Meu Carrinho'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $deliveryEnabled = (bool) ($config['delivery_enabled'] ?? false);
    $pickupEnabled = (bool) ($config['pickup_enabled'] ?? true);
    $deliveryFee = (float) ($config['delivery_fee'] ?? 0);
@endphp

<div class="mb-4">
    <a href="{{ route('portal.store.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Continuar comprando
    </a>
</div>

<h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5 mb-6">
    <i class="fas fa-shopping-cart" style="color: {{ $primary }}"></i>
    <span>Meu Carrinho</span>
</h1>

@if(empty($summary['items']))
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-shopping-basket text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium mb-4">Seu carrinho está vazio.</p>
        <a href="{{ route('portal.store.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold" style="background: {{ $primary }}">
            <i class="fas fa-store"></i> Explorar Loja Online
        </a>
    </div>
@else
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-3">
            @foreach($summary['items'] as $item)
                <div class="bg-white rounded-2xl shadow-sm border {{ $item['issue'] ? 'border-red-300 bg-red-50/30' : 'border-gray-100' }} p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">
                            {{ $item['item_type'] === 'product' ? 'Produto' : 'Serviço' }}
                        </span>
                        <h3 class="text-base font-bold text-gray-800 mt-1">{{ $item['name'] }}</h3>
                        @if($item['item_type'] === 'service')
                            <p class="text-xs text-gray-500 mt-0.5">
                                Pet: <strong>{{ $item['pet_name'] ?? '-' }}</strong> &middot;
                                {{ $item['scheduled_date'] ?? '-' }} às {{ $item['scheduled_time'] ?? '-' }}
                            </p>
                        @endif
                        <p class="text-xs text-gray-500 mt-0.5">
                            Unitário: R$ {{ number_format($item['unit_price'], 2, ',', '.') }} &middot;
                            <strong>Subtotal: R$ {{ number_format($item['subtotal'], 2, ',', '.') }}</strong>
                        </p>
                        @if($item['issue'])
                            <p class="text-xs font-semibold text-red-600 mt-1"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $item['issue'] }}</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        @if($item['item_type'] === 'product')
                            <form method="POST" action="{{ route('portal.cart.update', $item['id']) }}" class="flex items-center gap-1.5 m-0">
                                @csrf
                                @method('PATCH')
                                <input type="number" name="quantity" value="{{ (float) $item['quantity'] }}" min="1" step="1"
                                       class="w-16 rounded-lg border border-gray-300 px-2 py-1.5 text-xs text-center">
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-gray-200 text-xs text-gray-700 hover:bg-gray-50">OK</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('portal.cart.remove', $item['id']) }}" class="m-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-xs text-red-600 hover:bg-red-50" title="Remover">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 h-fit">
            <h2 class="text-lg font-bold text-gray-800 mb-4">Finalizar Pedido</h2>

            <form method="POST" action="{{ route('portal.checkout.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-semibold uppercase text-gray-500 mb-1" for="branch_id">Unidade *</label>
                    <select name="branch_id" id="branch_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" {{ (int) old('branch_id', $defaultBranchId) === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase text-gray-500 mb-1" for="fulfillment_type">Recebimento *</label>
                    <select name="fulfillment_type" id="fulfillment_type" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white"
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
                </div>

                <div id="deliveryFields" class="{{ old('fulfillment_type', $fulfillment) === 'delivery' ? '' : 'hidden' }} space-y-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-gray-500 mb-1" for="delivery_address">Endereço de Entrega *</label>
                        <textarea name="delivery_address" id="delivery_address" rows="2" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm"
                                  placeholder="Rua, número, bairro, cidade, CEP...">{{ old('delivery_address', $savedAddress) }}</textarea>
                    </div>
                    <p class="text-xs text-amber-700 bg-amber-50 p-2.5 rounded-xl">
                        <i class="fas fa-info-circle mr-1"></i> Pedidos com entrega passam por conferência rápida de área pela equipe antes da liberação do PIX.
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase text-gray-500 mb-1" for="notes">Observações</label>
                    <textarea name="notes" id="notes" rows="2" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm"
                              placeholder="Opcional...">{{ old('notes') }}</textarea>
                </div>

                <div class="pt-3 border-t border-gray-100 space-y-1.5 text-sm">
                    <div class="flex justify-between text-gray-600">
                        <span>Subtotal</span>
                        <span>R$ {{ number_format($summary['subtotal'], 2, ',', '.') }}</span>
                    </div>
                    @if($summary['delivery_fee'] > 0)
                        <div class="flex justify-between text-gray-600">
                            <span>Taxa de entrega</span>
                            <span>R$ {{ number_format($summary['delivery_fee'], 2, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between text-lg font-bold text-gray-800 pt-2 border-t border-gray-100">
                        <span>Total estimado</span>
                        <span style="color: {{ $primary }}">R$ {{ number_format($summary['total'], 2, ',', '.') }}</span>
                    </div>
                </div>

                <button type="submit" {{ $summary['has_unavailable'] ? 'disabled' : '' }}
                        class="w-full py-3 rounded-xl text-white font-semibold shadow-sm hover:opacity-95 transition disabled:opacity-50"
                        style="background: {{ $primary }}">
                    <i class="fas fa-qrcode mr-1"></i> Concluir Pedido e Gerar PIX
                </button>
            </form>
        </div>
    </div>
@endif
@endsection
