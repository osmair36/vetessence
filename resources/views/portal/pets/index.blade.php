@extends('portal.layouts.app', ['title' => 'Meus Pets'])

@section('content')
@php($primary = branding('primary_color', '#455e36'))

<div class="mb-4">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>
</div>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-paw" style="color: {{ $primary }}"></i>
            <span>Meus Pets</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Consulte e gerencie os dados dos seus animais cadastrados.</p>
    </div>

    <div class="flex items-center gap-3 flex-wrap">
        @if($inactiveCount > 0)
            <a href="{{ route('portal.pets.index', $showInactive ? [] : ['inativos' => 1]) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                <i class="fas {{ $showInactive ? 'fa-eye-slash' : 'fa-eye' }}"></i>
                <span>{{ $showInactive ? 'Ocultar inativos' : "Mostrar inativos ({$inactiveCount})" }}</span>
            </a>
        @endif

        <a href="{{ route('portal.pets.create') }}"
           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition"
           style="background: {{ $primary }}">
            <i class="fas fa-plus"></i>
            <span>Cadastrar Novo Pet</span>
        </a>
    </div>
</div>

@if($pets->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <div class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center bg-gray-100">
            <i class="fas fa-paw text-3xl text-gray-400"></i>
        </div>
        <h2 class="text-lg font-semibold text-gray-800">Nenhum pet cadastrado ainda</h2>
        <p class="text-sm text-gray-500 mt-1 mb-6 max-w-md mx-auto">
            Cadastre seu companheiro para acompanhar vacinas, agendamentos e histórico de saúde em um só lugar.
        </p>
        <a href="{{ route('portal.pets.create') }}"
           class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white font-semibold shadow-sm hover:opacity-95 transition"
           style="background: {{ $primary }}">
            <i class="fas fa-plus"></i>
            <span>Cadastrar meu primeiro pet</span>
        </a>
    </div>
@else
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($pets as $pet)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 hover:shadow-md transition overflow-hidden flex flex-col {{ !$pet->is_active ? 'opacity-75' : '' }}">
                <a href="{{ route('portal.pets.show', $pet->id) }}" class="p-5 flex-1 block">
                    <div class="flex items-center gap-4 mb-4">
                        @if($pet->photo_url)
                            <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}"
                                 class="w-16 h-16 rounded-full object-cover border-2 border-gray-100 shrink-0">
                        @else
                            <div class="w-16 h-16 rounded-full flex items-center justify-center shrink-0" style="background: color-mix(in srgb, {{ $primary }} 12%, white); color: {{ $primary }};">
                                <i class="fas fa-paw text-2xl"></i>
                            </div>
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-lg font-bold text-gray-800 truncate">{{ $pet->name }}</h3>
                                @if(!$pet->is_active)
                                    <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-gray-200 text-gray-700">Inativo</span>
                                @elseif($pet->isPendingPortalReview())
                                    <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-amber-100 text-amber-800">Em validação</span>
                                @else
                                    <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-green-100 text-green-800">Ativo</span>
                                @endif
                            </div>
                            <p class="text-sm text-gray-500 truncate">
                                {{ $pet->species_label }} &middot; {{ $pet->breed ?: 'SRD' }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs text-gray-600 pt-3 border-t border-gray-100">
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-venus-mars text-gray-400"></i>
                            <span>{{ $pet->gender_label }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-birthday-cake text-gray-400"></i>
                            <span>{{ $pet->age ?? ($pet->birth_date ? $pet->birth_date->format('d/m/Y') : 'Idade não informada') }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-weight text-gray-400"></i>
                            <span>{{ $pet->latest_weight !== null ? number_format($pet->latest_weight, 2, ',', '.') . ' kg' : 'Peso não informado' }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-user-tag text-gray-400"></i>
                            <span>{{ ($pet->pivot->is_primary ?? false) ? 'Tutor principal' : 'Responsável' }}</span>
                        </div>
                    </div>
                </a>

                <div class="px-5 py-3 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-xs font-medium">
                    <a href="{{ route('portal.pets.show', $pet->id) }}" class="hover:underline" style="color: {{ $primary }}">
                        Ver ficha completa <i class="fas fa-chevron-right ml-1"></i>
                    </a>
                    @if(($pet->pivot->is_primary ?? false) || ($pet->pivot->can_edit ?? false))
                        <a href="{{ route('portal.pets.edit', $pet->id) }}" class="text-gray-600 hover:text-gray-900">
                            <i class="fas fa-edit mr-1"></i>Editar
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
