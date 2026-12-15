@extends('portal.layouts.app', ['title' => 'Meus Pedidos'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>
    <a href="{{ route('portal.store.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95" style="background: {{ $primary }}">
        <i class="fas fa-store"></i> Ir para a Loja
    </a>
</div>

<h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5 mb-6">
    <i class="fas fa-box" style="color: {{ $primary }}"></i>
    <span>Meus Pedidos</span>
</h1>

@if($orders->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-shopping-bag text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium mb-4">Você ainda não realizou nenhum pedido online.</p>
        <a href="{{ route('portal.store.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold" style="background: {{ $primary }}">
            <i class="fas fa-store"></i> Conhecer Produtos e Serviços
        </a>
    </div>
@else
    <div class="space-y-3.5">
        @foreach($orders as $order)
            <a href="{{ route('portal.orders.show', $order->id) }}"
               class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:shadow-md transition block">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-gray-800 text-base">Pedido #{{ $order->order_number }}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $order->isPaid() ? 'bg-green-100 text-green-800' : (in_array($order->status, ['cancelled', 'expired'], true) ? 'bg-gray-200 text-gray-700' : 'bg-amber-100 text-amber-800') }}">
                            {{ $order->statusLabel() }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ $order->created_at?->format('d/m/Y H:i') }} &middot;
                        {{ $order->fulfillmentLabel() }} &middot;
                        {{ $order->items->count() }} item(ns)
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-lg font-bold" style="color: {{ $primary }}">R$ {{ number_format((float) $order->total, 2, ',', '.') }}</span>
                    <i class="fas fa-chevron-right text-gray-300 text-xs"></i>
                </div>
            </a>
        @endforeach
    </div>

    <div class="mt-6">{{ $orders->links() }}</div>
@endif
@endsection
