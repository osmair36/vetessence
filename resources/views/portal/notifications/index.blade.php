@extends('portal.layouts.app', ['title' => 'Notificações'])

@section('content')
<x-portal.page-header
    kicker="Comunicação"
    title="Central de Notificações"
    subtitle="Avisos sobre exames liberados, vacinas, agendamentos e pedidos."
    icon="fa-bell"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        <a href="{{ route('portal.preferences.edit') }}" class="portal-btn portal-btn-outline text-xs px-4">
            <i class="fas fa-sliders-h" aria-hidden="true"></i>
            <span>Preferências</span>
        </a>

        @if($unreadCount > 0)
            <form method="POST" action="{{ route('portal.notifications.read-all') }}" class="m-0">
                @csrf
                <button type="submit" class="portal-btn portal-btn-primary text-xs px-4">
                    <i class="fas fa-check-double" aria-hidden="true"></i>
                    <span>Marcar todas como lidas ({{ $unreadCount }})</span>
                </button>
            </form>
        @endif
    </x-slot:actions>
</x-portal.page-header>

<section class="portal-card p-4 sm:p-5 mb-6 portal-fade-in" aria-label="Filtrar notificações">
    <div class="flex items-center gap-2 flex-wrap">
        <a href="{{ route('portal.notifications.index', array_filter(['categoria' => $category])) }}"
           @if(!$onlyUnread) aria-current="page" @endif
           class="inline-flex items-center justify-center px-4 min-h-[44px] rounded-full text-xs font-bold transition {{ !$onlyUnread ? 'bg-[#163026] text-white' : 'bg-[#F2ECE1] text-[#414B45] hover:bg-[#E4DCCE]' }}">
            Todas
        </a>
        <a href="{{ route('portal.notifications.index', array_filter(['nao_lidas' => 1, 'categoria' => $category])) }}"
           @if($onlyUnread) aria-current="page" @endif
           class="inline-flex items-center justify-center px-4 min-h-[44px] rounded-full text-xs font-bold transition {{ $onlyUnread ? 'bg-[#163026] text-white' : 'bg-[#F2ECE1] text-[#414B45] hover:bg-[#E4DCCE]' }}">
            Não lidas ({{ $unreadCount }})
        </a>

        <form method="GET" action="{{ route('portal.notifications.index') }}" class="ml-auto">
            @if($onlyUnread)<input type="hidden" name="nao_lidas" value="1">@endif
            <label for="notif-category-select" class="sr-only">Filtrar por categoria</label>
            <select id="notif-category-select" name="categoria" class="portal-input min-h-[44px] py-1.5 text-xs w-auto min-w-[180px]" onchange="this.form.submit()">
                <option value="">Todas as categorias</option>
                @foreach($categories as $cKey => $cLabel)
                    <option value="{{ $cKey }}" {{ $category === $cKey ? 'selected' : '' }}>{{ $cLabel }}</option>
                @endforeach
            </select>
        </form>
    </div>
</section>

@if($items->isEmpty())
    <x-portal.empty-state
        icon="fa-bell-slash"
        title="Nenhuma notificação encontrada"
        description="Quando houver atualizações sobre seus pets, agendamentos ou pedidos, elas aparecerão aqui."
    />
@else
    <div class="space-y-3">
        @foreach($items as $notif)
            <article class="portal-card p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-4 {{ $notif->isRead() ? 'opacity-90' : 'border-[#C7DDD0] bg-[#E8EFEA]/45' }}">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                        <i class="fas {{ $notif->category_icon }}" aria-hidden="true"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <x-portal.status-badge tone="neutral">{{ $notif->category_label }}</x-portal.status-badge>
                            @if(!$notif->isRead())
                                <x-portal.status-badge tone="terracotta">Nova</x-portal.status-badge>
                            @endif
                            <span class="text-xs text-[#5C6760] portal-tabular">{{ $notif->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <h2 class="text-sm sm:text-base font-bold text-[#163026] mt-1.5">{{ $notif->title }}</h2>
                        <p class="text-sm text-[#414B45] mt-0.5 leading-relaxed">{{ $notif->body }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('portal.notifications.read', $notif->id) }}" class="m-0">
                        @csrf
                        <button type="submit" class="portal-btn text-xs px-4 min-h-[44px] {{ $notif->action_url ? 'portal-btn-primary' : 'portal-btn-outline' }}">
                            <span>{{ $notif->action_label ?: ($notif->isRead() ? 'Lida' : 'Marcar como lida') }}</span>
                            @if($notif->action_url)<i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>@endif
                        </button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>

    <div class="mt-6">{{ $items->links() }}</div>
@endif
@endsection
