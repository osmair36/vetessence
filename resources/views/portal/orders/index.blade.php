@extends('portal.layouts.app', ['title' => 'Meus Pedidos'])

@section('content')
<x-portal.page-header
    kicker="Compras & Acompanhamento"
    title="Meus Pedidos"
    subtitle="Acompanhe o status dos seus pedidos online, pagamentos PIX e retiradas."
    icon="fa-box"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        <a href="{{ route('portal.store.index') }}" class="portal-btn portal-btn-primary text-sm">
            <i class="fas fa-store" aria-hidden="true"></i>
            <span>Ir para a Loja</span>
        </a>
    </x-slot:actions>
</x-portal.page-header>

@if($orders->isEmpty())
    <x-portal.empty-state
        icon="fa-shopping-bag"
        title="Nenhum pedido realizado ainda"
        description="Você ainda não realizou nenhum pedido online."
        :action-url="route('portal.store.index')"
        action-label="Conhecer Produtos e Serviços"
        action-icon="fa-store"
    />
@else
    <div class="space-y-3.5">
        @foreach($orders as $order)
            @php
                $orderTone = $order->isPaid()
                    ? 'success'
                    : (in_array($order->status, ['cancelled', 'expired'], true) ? 'neutral' : 'terracotta');
            @endphp
            <a href="{{ route('portal.orders.show', $order->id) }}"
               class="portal-card portal-card--interactive p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 block">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <span class="portal-display font-semibold text-[#163026] text-lg portal-tabular">Pedido #{{ $order->order_number }}</span>
                        <x-portal.status-badge :tone="$orderTone">{{ $order->statusLabel() }}</x-portal.status-badge>
                    </div>
                    <p class="text-xs text-[#5C6760] mt-1.5 portal-tabular">
                        {{ $order->created_at?->format('d/m/Y H:i') }} &middot;
                        {{ $order->fulfillmentLabel() }} &middot;
                        {{ $order->items->count() }} item(ns)
                    </p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="portal-display text-xl font-semibold text-[#163026] portal-tabular">R$ {{ number_format((float) $order->total, 2, ',', '.') }}</span>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </div>
            </a>
        @endforeach
    </div>

    <div class="mt-6">{{ $orders->links() }}</div>
@endif
@endsection
