@extends('portal.layouts.app', ['title' => 'Notificações'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>

    <div class="flex items-center gap-2.5 flex-wrap">
        <a href="{{ route('portal.preferences.edit') }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50">
            <i class="fas fa-sliders-h"></i> Preferências
        </a>

        @if($unreadCount > 0)
            <form method="POST" action="{{ route('portal.notifications.read-all') }}" class="m-0">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-white text-xs font-semibold hover:opacity-95" style="background: {{ $primary }}">
                    <i class="fas fa-check-double"></i> Marcar todas como lidas ({{ $unreadCount }})
                </button>
            </form>
        @endif
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2.5">
        <i class="fas fa-bell" style="color: {{ $primary }}"></i>
        <span>Central de Notificações</span>
    </h1>
    <p class="text-sm text-gray-500 mt-1">Avisos sobre exames liberados, vacinas, agendamentos e pedidos.</p>

    <div class="flex items-center gap-2 flex-wrap mt-4 pt-4 border-t border-gray-100">
        <a href="{{ route('portal.notifications.index', array_filter(['categoria' => $category])) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold {{ !$onlyUnread ? 'text-white' : 'bg-gray-100 text-gray-600' }}"
           @if(!$onlyUnread) style="background: {{ $primary }}" @endif>
            Todas
        </a>
        <a href="{{ route('portal.notifications.index', array_filter(['nao_lidas' => 1, 'categoria' => $category])) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold {{ $onlyUnread ? 'text-white' : 'bg-gray-100 text-gray-600' }}"
           @if($onlyUnread) style="background: {{ $primary }}" @endif>
            Não lidas ({{ $unreadCount }})
        </a>

        <form method="GET" action="{{ route('portal.notifications.index') }}" class="ml-auto">
            @if($onlyUnread)<input type="hidden" name="nao_lidas" value="1">@endif
            <select name="categoria" class="rounded-xl border border-gray-300 px-3 py-1.5 text-xs bg-white" onchange="this.form.submit()">
                <option value="">Todas as categorias</option>
                @foreach($categories as $cKey => $cLabel)
                    <option value="{{ $cKey }}" {{ $category === $cKey ? 'selected' : '' }}>{{ $cLabel }}</option>
                @endforeach
            </select>
        </form>
    </div>
</div>

@if($items->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-bell-slash text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhuma notificação encontrada.</p>
    </div>
@else
    <div class="space-y-3">
        @foreach($items as $notif)
            <div class="bg-white rounded-2xl shadow-sm border {{ $notif->isRead() ? 'border-gray-100 opacity-85' : 'border-green-200 bg-green-50/20' }} p-4 sm:p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas {{ $notif->category_icon }}" style="color: {{ $primary }}"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-[11px] font-semibold text-gray-600">{{ $notif->category_label }}</span>
                            @if(!$notif->isRead())
                                <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 text-[11px] font-semibold">Nova</span>
                            @endif
                            <span class="text-xs text-gray-400">{{ $notif->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <h3 class="text-sm sm:text-base font-bold text-gray-800 mt-1">{{ $notif->title }}</h3>
                        <p class="text-sm text-gray-600 mt-0.5">{{ $notif->body }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('portal.notifications.read', $notif->id) }}" class="m-0">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold {{ $notif->action_url ? 'text-white' : 'border border-gray-200 text-gray-700 bg-white' }}"
                                @if($notif->action_url) style="background: {{ $primary }}" @endif>
                            <span>{{ $notif->action_label ?: ($notif->isRead() ? 'Lida' : 'Marcar como lida') }}</span>
                            @if($notif->action_url)<i class="fas fa-arrow-right text-[10px]"></i>@endif
                        </button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-6">{{ $items->links() }}</div>
@endif
@endsection
