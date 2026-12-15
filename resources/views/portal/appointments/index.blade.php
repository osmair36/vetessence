@extends('portal.layouts.app', ['title' => 'Agendamentos e Consultas'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Início
    </a>
</div>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-calendar-check" style="color: {{ $primary }}"></i>
            <span>Agendamentos e Consultas</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Acompanhe, confirme, reagende ou solicite novos atendimentos.</p>
    </div>

    <div class="flex items-center gap-3 flex-wrap">
        @if(isset($pets) && $pets->count() > 1)
            <form method="GET" action="{{ route('portal.appointments.index') }}">
                <select name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
                    <option value="">Todos os pets</option>
                    @foreach($pets as $p)
                        <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif

        <a href="{{ route('portal.appointments.create') }}"
           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition"
           style="background: {{ $primary }}">
            <i class="fas fa-calendar-plus"></i>
            <span>Agendar Consulta</span>
        </a>
    </div>
</div>

@if($upcoming->isNotEmpty())
    <h2 class="text-sm font-semibold uppercase tracking-wide text-green-700 mb-3 flex items-center gap-2">
        <i class="fas fa-clock"></i> Próximos Atendimentos ({{ $upcoming->count() }})
    </h2>
    <div class="space-y-3.5 mb-8">
        @foreach($upcoming as $appt)
            <a href="{{ route('portal.appointments.show', $appt->id) }}"
               class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:shadow-md transition block">
                <div class="flex items-center gap-4">
                    @if($appt->pet && $appt->pet->photo_url)
                        <img src="{{ $appt->pet->photo_url }}" alt="{{ $appt->pet->name }}" class="w-12 h-12 rounded-full object-cover border shrink-0">
                    @else
                        <div class="w-12 h-12 rounded-full bg-green-50 flex items-center justify-center shrink-0">
                            <i class="fas fa-paw text-lg" style="color: {{ $primary }}"></i>
                        </div>
                    @endif
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-gray-800 text-base">{{ $appt->pet->name ?? 'Pet' }}</span>
                            <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">{{ $appt->type_label }}</span>
                        </div>
                        <p class="text-sm font-medium text-gray-700 mt-0.5">
                            {{ $appt->date?->format('d/m/Y') }} às {{ $appt->time?->format('H:i') }}
                        </p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ $appt->branch->name ?? '' }}
                            @if($appt->vet) &middot; {{ $appt->vet->name }} @endif
                            &middot; {{ strip_tags((string) ($appt->reason ?: 'Consulta')) }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $appt->status === 'confirmed' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' }}">
                        {{ $appt->status_label }}
                    </span>
                    <i class="fas fa-chevron-right text-gray-300 text-xs"></i>
                </div>
            </a>
        @endforeach
    </div>
@endif

<h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 mb-3 flex items-center gap-2">
    <i class="fas fa-history"></i> Histórico de Atendimentos
</h2>
@if($past->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-calendar text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum histórico de atendimentos encontrado.</p>
    </div>
@else
    <div class="space-y-3">
        @foreach($past as $appt)
            <a href="{{ route('portal.appointments.show', $appt->id) }}"
               class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:shadow-md transition block">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-bold text-gray-800">{{ $appt->pet->name ?? 'Pet' }}</span>
                        <span class="text-xs text-gray-400">{{ $appt->type_label }}</span>
                    </div>
                    <p class="text-sm text-gray-600">{{ $appt->date?->format('d/m/Y') }} às {{ $appt->time?->format('H:i') }}</p>
                    <p class="text-xs text-gray-400 mt-0.5">{{ $appt->branch->name ?? '' }} &middot; {{ strip_tags((string) ($appt->reason ?: 'Consulta')) }}</p>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $appt->status === 'cancelled' ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-700' }}">
                    {{ $appt->status_label }}
                </span>
            </a>
        @endforeach
    </div>
@endif
@endsection
