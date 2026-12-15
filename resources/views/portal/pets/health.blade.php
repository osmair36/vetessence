@extends('portal.layouts.app', ['title' => 'Histórico de Saúde — ' . $pet->name])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $filters = [
        '' => 'Todos',
        'medical_record' => 'Prontuários',
        'vaccination' => 'Vacinas',
        'exam' => 'Exames',
        'prescription' => 'Receitas',
        'document' => 'Certificados',
        'appointment' => 'Consultas',
    ];
@endphp

<div class="mb-4 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('portal.pets.show', $pet->id) }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Ficha de {{ $pet->name }}
    </a>
    <div class="flex items-center gap-2 flex-wrap text-xs">
        <a href="{{ route('portal.vaccinations.index', ['pet_id' => $pet->id]) }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-syringe mr-1"></i>Vacinas
        </a>
        <a href="{{ route('portal.exams.index', ['pet_id' => $pet->id]) }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-flask mr-1"></i>Exames
        </a>
        <a href="{{ route('portal.prescriptions.index', ['pet_id' => $pet->id]) }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-prescription mr-1"></i>Receitas
        </a>
        <a href="{{ route('portal.documents.index', ['pet_id' => $pet->id]) }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-folder-open mr-1"></i>Documentos
        </a>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mb-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-heartbeat" style="color: {{ $primary }}"></i>
                <span>Linha do Tempo de Saúde — {{ $pet->name }}</span>
            </h1>
            <p class="text-sm text-gray-500 mt-1">{{ $pet->species_label }} &middot; {{ $pet->breed ?: 'SRD' }} &middot; {{ $pet->age ?? '-' }}</p>
        </div>

        <div class="flex items-center gap-3 text-center text-xs">
            <div class="px-3.5 py-2 rounded-xl bg-green-50 border border-green-100">
                <div class="text-lg font-bold text-green-700">{{ $vacSummary['counts']['up_to_date'] }}</div>
                <div class="text-green-600">Em dia</div>
            </div>
            <div class="px-3.5 py-2 rounded-xl bg-blue-50 border border-blue-100">
                <div class="text-lg font-bold text-blue-700">{{ $vacSummary['counts']['upcoming'] }}</div>
                <div class="text-blue-600">Próximas</div>
            </div>
            <div class="px-3.5 py-2 rounded-xl bg-red-50 border border-red-100">
                <div class="text-lg font-bold text-red-700">{{ $vacSummary['counts']['overdue'] }}</div>
                <div class="text-red-600">Atrasadas</div>
            </div>
        </div>
    </div>

    <div class="flex items-center gap-2 flex-wrap mt-5 pt-4 border-t border-gray-100">
        @foreach($filters as $key => $label)
            @php
                $active = ($selectedCategory ?? '') === $key;
            @endphp
            <a href="{{ route('portal.pets.health', array_filter(['id' => $pet->id, 'tipo' => $key ?: null])) }}"
               class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition {{ $active ? 'text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}"
               @if($active) style="background: {{ $primary }}" @endif>
                {{ $label }}
            </a>
        @endforeach
    </div>
</div>

@if($timeline->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-notes-medical text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum registro clínico publicado encontrado para este filtro.</p>
        <p class="text-xs text-gray-400 mt-1">Apenas registros autorizados e liberados pela clínica são exibidos no portal.</p>
    </div>
@else
    <div class="space-y-4">
        @foreach($timeline as $event)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 flex flex-col sm:flex-row sm:items-start gap-4">
                <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 bg-gray-100 text-gray-700">
                    <i class="fas {{ $event['icon'] }} text-lg" style="color: {{ $primary }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $event['label'] }}</span>
                        <span class="text-xs text-gray-500">
                            {{ $event['date'] ? \Carbon\Carbon::parse($event['date'])->format('d/m/Y') : '-' }}
                        </span>
                    </div>
                    <h3 class="text-base font-bold text-gray-800 mt-0.5">{{ $event['title'] }}</h3>
                    @if(!empty($event['subtitle']))
                        <p class="text-xs text-gray-500 mt-0.5">{{ $event['subtitle'] }}</p>
                    @endif
                    @if(!empty($event['details']))
                        <p class="text-sm text-gray-600 mt-2 line-clamp-3">{{ strip_tags((string) $event['details']) }}</p>
                    @endif
                    @if(!empty($event['meta']))
                        <span class="inline-block mt-2 px-2.5 py-0.5 rounded-full bg-gray-100 text-xs text-gray-600">{{ $event['meta'] }}</span>
                    @endif
                </div>
                @if(!empty($event['action_url']))
                    <div class="shrink-0">
                        <a href="{{ $event['action_url'] }}"
                           @if(!empty($event['action_target'])) target="{{ $event['action_target'] }}" rel="noopener" @endif
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white hover:opacity-95 transition"
                           style="background: {{ $primary }}">
                            <span>{{ $event['action_label'] }}</span>
                            <i class="fas fa-arrow-right text-[10px]"></i>
                        </a>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
@endsection
