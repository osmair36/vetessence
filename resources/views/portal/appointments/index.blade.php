@extends('portal.layouts.app', ['title' => 'Agendamentos e Consultas'])

@section('content')
<x-portal.page-header
    kicker="Agenda Veterinária"
    title="Agendamentos e Consultas"
    subtitle="Acompanhe, confirme, reagende ou solicite novos atendimentos."
    icon="fa-calendar-check"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        @if(isset($pets) && $pets->count() > 1)
            <form method="GET" action="{{ route('portal.appointments.index') }}">
                <label for="filter-pet-appointments" class="sr-only">Filtrar por pet</label>
                <select id="filter-pet-appointments" name="pet_id" class="portal-input py-2 text-sm min-h-[44px] w-auto min-w-[160px]" onchange="this.form.submit()">
                    <option value="">Todos os pets</option>
                    @foreach($pets as $p)
                        <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif

        <a href="{{ route('portal.appointments.create') }}" class="portal-btn portal-btn-primary text-sm">
            <i class="fas fa-calendar-plus" aria-hidden="true"></i>
            <span>Agendar Consulta</span>
        </a>
    </x-slot:actions>
</x-portal.page-header>

@if($upcoming->isNotEmpty())
    <h2 class="portal-kicker mb-3">
        <i class="fas fa-clock" aria-hidden="true"></i>
        Próximos Atendimentos ({{ $upcoming->count() }})
    </h2>
    <div class="space-y-3.5 mb-8">
        @foreach($upcoming as $appt)
            <a href="{{ route('portal.appointments.show', $appt->id) }}"
               class="portal-card portal-card--interactive p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 block">
                <div class="flex items-center gap-4 min-w-0">
                    @if($appt->pet && $appt->pet->photo_url)
                        <img src="{{ $appt->pet->photo_url }}" alt="{{ $appt->pet->name }}" class="w-12 h-12 rounded-2xl object-cover border border-[#E4DCCE] shrink-0">
                    @else
                        <div class="w-12 h-12 rounded-2xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                            <i class="fas fa-paw text-lg" aria-hidden="true"></i>
                        </div>
                    @endif
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-[#163026] text-base">{{ $appt->pet->name ?? 'Pet' }}</span>
                            <x-portal.status-badge tone="neutral">{{ $appt->type_label }}</x-portal.status-badge>
                        </div>
                        <p class="text-sm font-semibold text-[#232925] mt-1 portal-tabular">
                            {{ $appt->date?->format('d/m/Y') }} às {{ $appt->time?->format('H:i') }}
                        </p>
                        <p class="text-xs text-[#5C6760] mt-0.5 truncate">
                            {{ $appt->branch->name ?? '' }}
                            @if($appt->vet) &middot; {{ $appt->vet->name }} @endif
                            &middot; {{ strip_tags((string) ($appt->reason ?: 'Consulta')) }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 shrink-0">
                    <x-portal.status-badge :tone="$appt->status === 'confirmed' ? 'success' : 'info'">
                        {{ $appt->status_label }}
                    </x-portal.status-badge>
                    <i class="fas fa-chevron-right text-[#7D8881] text-xs" aria-hidden="true"></i>
                </div>
            </a>
        @endforeach
    </div>
@endif

<h2 class="portal-kicker mb-3">
    <i class="fas fa-history" aria-hidden="true"></i>
    Histórico de Atendimentos
</h2>
@if($past->isEmpty())
    <x-portal.empty-state
        icon="fa-calendar"
        title="Nenhum histórico de atendimentos encontrado"
        description="Quando seus atendimentos forem concluídos ou cancelados, eles aparecerão aqui."
        :action-url="route('portal.appointments.create')"
        action-label="Agendar Consulta"
        action-icon="fa-calendar-plus"
    />
@else
    <div class="space-y-3">
        @foreach($past as $appt)
            <a href="{{ route('portal.appointments.show', $appt->id) }}"
               class="portal-card p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 block">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-[#163026]">{{ $appt->pet->name ?? 'Pet' }}</span>
                        <span class="text-xs text-[#5C6760]">{{ $appt->type_label }}</span>
                    </div>
                    <p class="text-sm text-[#414B45] mt-0.5 portal-tabular">{{ $appt->date?->format('d/m/Y') }} às {{ $appt->time?->format('H:i') }}</p>
                    <p class="text-xs text-[#5C6760] mt-0.5 truncate">{{ $appt->branch->name ?? '' }} &middot; {{ strip_tags((string) ($appt->reason ?: 'Consulta')) }}</p>
                </div>
                <x-portal.status-badge :tone="$appt->status === 'cancelled' ? 'danger' : 'neutral'">
                    {{ $appt->status_label }}
                </x-portal.status-badge>
            </a>
        @endforeach
    </div>
@endif
@endsection
