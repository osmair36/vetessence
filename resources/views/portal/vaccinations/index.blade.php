@extends('portal.layouts.app', ['title' => 'Carteira de Vacinação'])

@section('content')
@php
    $tabs = [
        'todas' => 'Todas (' . $counts['total'] . ')',
        'atrasadas' => 'Atrasadas',
        'proximas' => 'Próximas',
        'em_dia' => 'Em dia / Aplicadas',
    ];
@endphp

<x-portal.page-header
    kicker="Proteção Preventiva"
    title="Vacinas e Preventivos"
    subtitle="Acompanhe vacinas, vermífugos e antiparasitários aplicados e próximas doses."
    icon="fa-syringe"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        @if($pets->count() > 1)
            <form method="GET" action="{{ route('portal.vaccinations.index') }}">
                <input type="hidden" name="filtro" value="{{ $selectedTab }}">
                <label for="vac-pet-filter" class="sr-only">Filtrar por pet</label>
                <select id="vac-pet-filter" name="pet_id" class="portal-input py-2 text-sm min-h-[44px] w-auto min-w-[160px]" onchange="this.form.submit()">
                    <option value="">Todos os pets</option>
                    @foreach($pets as $p)
                        <option value="{{ $p->id }}" {{ $selectedPetId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </x-slot:actions>
</x-portal.page-header>

<div class="grid grid-cols-3 gap-3 sm:gap-4 mb-6">
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'em_dia'])) }}"
       class="portal-card p-4 text-center {{ $selectedTab === 'em_dia' ? 'ring-2 ring-[#163026] border-[#163026]' : '' }}">
        <div class="portal-display text-2xl font-bold text-[#1E4D3B] portal-tabular">{{ $counts['up_to_date'] }}</div>
        <div class="text-xs font-semibold text-[#5C6760] mt-0.5">Em dia</div>
    </a>
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'proximas'])) }}"
       class="portal-card p-4 text-center {{ $selectedTab === 'proximas' ? 'ring-2 ring-[#1F546B] border-[#1F546B]' : '' }}">
        <div class="portal-display text-2xl font-bold text-[#1F546B] portal-tabular">{{ $counts['upcoming'] }}</div>
        <div class="text-xs font-semibold text-[#5C6760] mt-0.5">Próximas</div>
    </a>
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'atrasadas'])) }}"
       class="portal-card p-4 text-center {{ $selectedTab === 'atrasadas' ? 'ring-2 ring-[#9B2C2C] border-[#9B2C2C]' : '' }}">
        <div class="portal-display text-2xl font-bold text-[#9B2C2C] portal-tabular">{{ $counts['overdue'] }}</div>
        <div class="text-xs font-semibold text-[#5C6760] mt-0.5">Atrasadas</div>
    </a>
</div>

<div class="flex items-center gap-2 mb-5 flex-wrap" role="navigation" aria-label="Filtrar vacinas">
    @foreach($tabs as $tabKey => $tabLabel)
        @php $active = $selectedTab === $tabKey; @endphp
        <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => $tabKey])) }}"
           @if($active) aria-current="page" @endif
           class="inline-flex items-center justify-center px-4 min-h-[44px] rounded-full text-xs font-bold transition {{ $active ? 'bg-[#163026] text-white' : 'bg-[#F2ECE1] text-[#414B45] hover:bg-[#E4DCCE]' }}">
            {{ $tabLabel }}
        </a>
    @endforeach
</div>

@if($vaccinations->isEmpty())
    <x-portal.empty-state
        icon="fa-syringe"
        title="Nenhum registro nesta categoria"
        description="Nenhum registro encontrado nesta categoria."
    />
@else
    <div class="space-y-3.5">
        @foreach($vaccinations as $vac)
            @php
                $tone = match ($vac->classification) {
                    'overdue' => 'danger',
                    'due_today' => 'warning',
                    'next_7_days', 'next_30_days', 'scheduled' => 'info',
                    'completed' => 'success',
                    default => 'neutral',
                };
            @endphp
            <article class="portal-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-4 min-w-0">
                    @if($vac->pet && $vac->pet->photo_url)
                        <img src="{{ $vac->pet->photo_url }}" alt="{{ $vac->pet->name }}" class="w-12 h-12 rounded-2xl object-cover border border-[#E4DCCE] shrink-0">
                    @else
                        <div class="w-12 h-12 rounded-2xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                            <i class="fas fa-syringe" aria-hidden="true"></i>
                        </div>
                    @endif
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-[#163026] text-base">{{ $vac->vaccine ?? 'Vacina' }}</span>
                            <x-portal.status-badge :tone="$tone">{{ $vac->classification_label }}</x-portal.status-badge>
                            <x-portal.status-badge tone="neutral">{{ $vac->record_type_label }}</x-portal.status-badge>
                        </div>
                        <p class="text-sm text-[#414B45] mt-1">Pet: <strong class="text-[#163026]">{{ $vac->pet->name ?? '-' }}</strong></p>
                        <div class="text-xs text-[#5C6760] mt-1.5 flex flex-wrap gap-x-4 gap-y-1 portal-tabular">
                            @if($vac->date)
                                <span>Aplicada em: {{ $vac->date->format('d/m/Y') }}</span>
                            @endif
                            @if($vac->effective_due_date)
                                <span class="font-bold {{ $vac->is_overdue ? 'text-[#9B2C2C]' : 'text-[#1F546B]' }}">
                                    Próxima dose: {{ $vac->effective_due_date->format('d/m/Y') }}
                                </span>
                            @endif
                            @if($vac->laboratory)
                                <span>Lab.: {{ $vac->laboratory }}</span>
                            @endif
                            @if($vac->batch)
                                <span>Lote: {{ $vac->batch }}</span>
                            @endif
                            @if($vac->vet)
                                <span>Profissional: {{ $vac->vet->name }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                @if($vac->effective_due_date && $vac->classification !== 'completed')
                    <a href="{{ route('portal.appointments.create', ['pet_id' => $vac->pet_id, 'reason' => 'Vacinação - ' . ($vac->vaccine ?? 'Vacina')]) }}"
                       class="portal-btn portal-btn-primary text-xs px-4 whitespace-nowrap shrink-0">
                        <i class="fas fa-calendar-plus" aria-hidden="true"></i> Agendar
                    </a>
                @endif
            </article>
        @endforeach
    </div>
@endif
@endsection
