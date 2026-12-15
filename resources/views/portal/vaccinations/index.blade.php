@extends('portal.layouts.app', ['title' => 'Carteira de Vacinação'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $tabs = [
        'todas' => 'Todas (' . $counts['total'] . ')',
        'atrasadas' => 'Atrasadas',
        'proximas' => 'Próximas',
        'em_dia' => 'Em dia / Aplicadas',
    ];
@endphp

<div class="mb-4">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>
</div>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-syringe" style="color: {{ $primary }}"></i>
            <span>Vacinas e Preventivos</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Acompanhe vacinas, vermífugos e antiparasitários aplicados e próximas doses.</p>
    </div>

    @if($pets->count() > 1)
        <form method="GET" action="{{ route('portal.vaccinations.index') }}">
            <input type="hidden" name="filtro" value="{{ $selectedTab }}">
            <select name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
                <option value="">Todos os pets</option>
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ $selectedPetId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </form>
    @endif
</div>

<div class="grid grid-cols-3 gap-3 sm:gap-4 mb-6">
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'em_dia'])) }}"
       class="rounded-2xl p-4 bg-white border {{ $selectedTab === 'em_dia' ? 'border-green-500 ring-2 ring-green-100' : 'border-gray-100' }} shadow-sm text-center">
        <div class="text-2xl font-bold text-green-700">{{ $counts['up_to_date'] }}</div>
        <div class="text-xs font-medium text-gray-600 mt-0.5">Em dia</div>
    </a>
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'proximas'])) }}"
       class="rounded-2xl p-4 bg-white border {{ $selectedTab === 'proximas' ? 'border-blue-500 ring-2 ring-blue-100' : 'border-gray-100' }} shadow-sm text-center">
        <div class="text-2xl font-bold text-blue-700">{{ $counts['upcoming'] }}</div>
        <div class="text-xs font-medium text-gray-600 mt-0.5">Próximas</div>
    </a>
    <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => 'atrasadas'])) }}"
       class="rounded-2xl p-4 bg-white border {{ $selectedTab === 'atrasadas' ? 'border-red-500 ring-2 ring-red-100' : 'border-gray-100' }} shadow-sm text-center">
        <div class="text-2xl font-bold text-red-700">{{ $counts['overdue'] }}</div>
        <div class="text-xs font-medium text-gray-600 mt-0.5">Atrasadas</div>
    </a>
</div>

<div class="flex items-center gap-2 mb-5 flex-wrap">
    @foreach($tabs as $tabKey => $tabLabel)
        @php
            $active = $selectedTab === $tabKey;
        @endphp
        <a href="{{ route('portal.vaccinations.index', array_filter(['pet_id' => $selectedPetId, 'filtro' => $tabKey])) }}"
           class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition {{ $active ? 'text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}"
           @if($active) style="background: {{ $primary }}" @endif>
            {{ $tabLabel }}
        </a>
    @endforeach
</div>

@if($vaccinations->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-syringe text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum registro encontrado nesta categoria.</p>
    </div>
@else
    <div class="space-y-3.5">
        @foreach($vaccinations as $vac)
            @php
                $badgeClasses = match ($vac->classification) {
                    'overdue' => 'bg-red-100 text-red-800',
                    'due_today' => 'bg-amber-100 text-amber-800',
                    'next_7_days', 'next_30_days', 'scheduled' => 'bg-blue-100 text-blue-800',
                    'completed' => 'bg-green-100 text-green-800',
                    default => 'bg-gray-100 text-gray-700',
                };
            @endphp
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    @if($vac->pet && $vac->pet->photo_url)
                        <img src="{{ $vac->pet->photo_url }}" alt="{{ $vac->pet->name }}" class="w-12 h-12 rounded-full object-cover border shrink-0">
                    @else
                        <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center shrink-0">
                            <i class="fas fa-syringe" style="color: {{ $primary }}"></i>
                        </div>
                    @endif
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-gray-800 text-base">{{ $vac->vaccine ?? 'Vacina' }}</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $badgeClasses }}">{{ $vac->classification_label }}</span>
                            <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">{{ $vac->record_type_label }}</span>
                        </div>
                        <p class="text-sm text-gray-600 mt-0.5">Pet: <strong>{{ $vac->pet->name ?? '-' }}</strong></p>
                        <div class="text-xs text-gray-500 mt-1 flex flex-wrap gap-x-4 gap-y-1">
                            @if($vac->date)
                                <span>Aplicada em: {{ $vac->date->format('d/m/Y') }}</span>
                            @endif
                            @if($vac->effective_due_date)
                                <span class="font-medium {{ $vac->is_overdue ? 'text-red-600' : 'text-blue-600' }}">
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
                       class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-white text-xs font-semibold hover:opacity-95 transition whitespace-nowrap"
                       style="background: {{ $primary }}">
                        <i class="fas fa-calendar-plus"></i> Agendar
                    </a>
                @endif
            </div>
        @endforeach
    </div>
@endif
@endsection
