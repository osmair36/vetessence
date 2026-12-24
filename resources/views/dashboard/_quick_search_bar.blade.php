@php
    $canQuickSearch = \Illuminate\Support\Facades\Gate::any(['pets', 'tutores']);
    $canCreatePet = \Illuminate\Support\Facades\Gate::allows('pets') && \Illuminate\Support\Facades\Route::has('pets.create');
    $canPdv = \Illuminate\Support\Facades\Gate::allows('pdv.access') && \Illuminate\Support\Facades\Route::has('pdv.index');
    $canVaccines = \Illuminate\Support\Facades\Gate::allows('vacinas') && \Illuminate\Support\Facades\Route::has('vaccinations.create');
@endphp

@if($canQuickSearch || $canCreatePet || $canPdv || $canVaccines)
<div class="dm-quick-bar" id="dmQuickBar" role="region" aria-label="Busca global e atalhos de balcão">
    @if($canQuickSearch)
    <div class="dm-global-search" id="dmGlobalSearch" data-search-url="{{ route('dashboard.quick-search') }}">
        <div class="dm-global-search-box">
            <i class="fas fa-search dm-global-search-icon" aria-hidden="true"></i>
            <input
                type="search"
                id="dmGlobalSearchInput"
                class="dm-global-search-input"
                placeholder="Buscar pet, tutor, telefone ou CPF... (Ctrl+F)"
                autocomplete="off"
                aria-label="Buscar pet, tutor, telefone ou CPF"
                aria-autocomplete="list"
                aria-controls="dmGlobalSearchResults"
                aria-expanded="false"
            >
            <button
                type="button"
                id="dmGlobalSearchClear"
                class="dm-global-search-clear"
                title="Limpar busca"
                aria-label="Limpar busca"
                hidden
            >&times;</button>
        </div>
        <div
            id="dmGlobalSearchResults"
            class="dm-global-search-results"
            role="listbox"
            aria-label="Resultados da busca global"
            hidden
        ></div>
    </div>
    @endif

    @if($canCreatePet || $canPdv || $canVaccines)
    <div class="dm-quick-actions" aria-label="Atalhos rápidos de balcão">
        @if($canCreatePet)
        <a href="{{ route('pets.create') }}"
           id="dmQuickActionNewPet"
           class="btn green dm-pill-action ab-interactive-3d ab-dashboard-card"
           title="Cadastrar um novo pet">
            <span>+ Novo Pet</span>
        </a>
        @endif

        @if($canPdv)
        <a href="{{ route('pdv.index') }}"
           id="dmQuickActionPdv"
           class="btn blue dm-pill-action ab-interactive-3d ab-dashboard-card"
           title="Abrir Ponto de Venda (PDV)">
            <span>Venda PDV</span>
        </a>
        @endif

        @if($canVaccines)
        <a href="{{ route('vaccinations.create') }}"
           id="dmQuickActionVaccine"
           class="btn yellow dm-pill-action ab-interactive-3d ab-dashboard-card"
           title="Registrar ou agendar vacina / preventivo">
            <span>Agendar Vacina</span>
        </a>
        @endif
    </div>
    @endif
</div>
@endif
