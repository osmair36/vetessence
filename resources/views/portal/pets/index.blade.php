@extends('portal.layouts.app', ['title' => 'Meus Pets'])

@section('content')
<x-portal.page-header
    kicker="Família & Cuidados"
    title="Meus Pets"
    subtitle="Consulte e gerencie os dados dos seus animais cadastrados."
    icon="fa-paw"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        @if($inactiveCount > 0)
            <a href="{{ route('portal.pets.index', $showInactive ? [] : ['inativos' => 1]) }}"
               class="portal-btn portal-btn-outline text-sm">
                <i class="fas {{ $showInactive ? 'fa-eye-slash' : 'fa-eye' }}" aria-hidden="true"></i>
                <span>{{ $showInactive ? 'Ocultar inativos' : "Mostrar inativos ({$inactiveCount})" }}</span>
            </a>
        @endif

        <a href="{{ route('portal.pets.create') }}" class="portal-btn portal-btn-primary text-sm">
            <i class="fas fa-plus" aria-hidden="true"></i>
            <span>Cadastrar Novo Pet</span>
        </a>
    </x-slot:actions>
</x-portal.page-header>

@if($pets->isEmpty())
    <x-portal.empty-state
        icon="fa-paw"
        title="Nenhum pet cadastrado ainda"
        description="Cadastre seu companheiro para acompanhar vacinas, agendamentos e histórico de saúde em um só lugar."
        :action-url="route('portal.pets.create')"
        action-label="Cadastrar meu primeiro pet"
        action-icon="fa-plus"
    />
@else
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($pets as $pet)
            <article class="portal-card portal-card--interactive overflow-hidden flex flex-col {{ !$pet->is_active ? 'bg-[#FAF8F4] border-dashed' : '' }}">
                <a href="{{ route('portal.pets.show', $pet->id) }}" class="p-5 flex-1 block">
                    <div class="flex items-center gap-4 mb-4">
                        @if($pet->photo_url)
                            <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}" width="64" height="64" loading="lazy" decoding="async"
                                 class="w-16 h-16 rounded-2xl object-cover border border-[#E4DCCE] shrink-0">
                        @else
                            <div class="w-16 h-16 rounded-2xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                                <i class="fas fa-paw text-2xl" aria-hidden="true"></i>
                            </div>
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="portal-display text-lg font-semibold text-[#163026] truncate">{{ $pet->name }}</h2>
                                @if(!$pet->is_active)
                                    <x-portal.status-badge tone="neutral">Inativo</x-portal.status-badge>
                                @elseif($pet->isPendingPortalReview())
                                    <x-portal.status-badge tone="warning">Em validação</x-portal.status-badge>
                                @else
                                    <x-portal.status-badge tone="success">Ativo</x-portal.status-badge>
                                @endif
                            </div>
                            <p class="text-sm text-[#5C6760] truncate mt-0.5">
                                {{ $pet->species_label }} &middot; {{ $pet->breed ?: 'SRD' }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs text-[#414B45] pt-3.5 border-t border-[#E4DCCE]">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-venus-mars text-[#486B58]" aria-hidden="true"></i>
                            <span>{{ $pet->gender_label }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-birthday-cake text-[#486B58]" aria-hidden="true"></i>
                            <span class="portal-tabular">{{ $pet->age ?? ($pet->birth_date ? $pet->birth_date->format('d/m/Y') : 'Idade não informada') }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-weight text-[#486B58]" aria-hidden="true"></i>
                            <span class="portal-tabular">{{ $pet->latest_weight !== null ? number_format($pet->latest_weight, 3, ',', '.') . ' kg' : 'Peso não informado' }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-user-tag text-[#486B58]" aria-hidden="true"></i>
                            <span>{{ ($pet->pivot->is_primary ?? false) ? 'Tutor principal' : 'Responsável' }}</span>
                        </div>
                    </div>
                </a>

                <div class="px-5 py-3 bg-[#FAF8F4] border-t border-[#E4DCCE] flex items-center justify-between gap-2 text-xs font-semibold">
                    <div class="flex items-center gap-3">
                        <a href="{{ route('portal.pets.show', $pet->id) }}" class="portal-link inline-flex items-center gap-1 min-h-[44px]" aria-label="Ver ficha completa de {{ $pet->name }}">
                            Ver ficha completa <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('portal.pets.health', $pet->id) }}" class="text-[#486B58] hover:text-[#163026] inline-flex items-center gap-1 min-h-[44px]" aria-label="Ver saúde de {{ $pet->name }}">
                            <i class="fas fa-heartbeat text-[11px]" aria-hidden="true"></i> Saúde
                        </a>
                    </div>
                    @if(($pet->pivot->is_primary ?? false) || ($pet->pivot->can_edit ?? false))
                        <a href="{{ route('portal.pets.edit', $pet->id) }}" class="text-[#5C6760] hover:text-[#163026] inline-flex items-center gap-1 min-h-[44px]" aria-label="Editar {{ $pet->name }}">
                            <i class="fas fa-edit" aria-hidden="true"></i> Editar
                        </a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
