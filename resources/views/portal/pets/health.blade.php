@extends('portal.layouts.app', ['title' => 'Histórico de Saúde — ' . $pet->name])

@section('content')
@php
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

<x-portal.page-header
    kicker="Prontuário & Timeline"
    :title="'Linha do Tempo de Saúde — ' . $pet->name"
    :subtitle="$pet->species_label . ' · ' . ($pet->breed ?: 'SRD') . ' · ' . ($pet->age ?? '-')"
    icon="fa-heartbeat"
    :back-url="route('portal.pets.show', $pet->id)"
    :back-label="'Ficha de ' . $pet->name"
>
    <x-slot:actions>
        <a href="{{ route('portal.vaccinations.index', ['pet_id' => $pet->id]) }}" class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[40px]">
            <i class="fas fa-syringe" aria-hidden="true"></i> Vacinas
        </a>
        <a href="{{ route('portal.exams.index', ['pet_id' => $pet->id]) }}" class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[40px]">
            <i class="fas fa-flask" aria-hidden="true"></i> Exames
        </a>
        <a href="{{ route('portal.prescriptions.index', ['pet_id' => $pet->id]) }}" class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[40px]">
            <i class="fas fa-prescription" aria-hidden="true"></i> Receitas
        </a>
        <a href="{{ route('portal.documents.index', ['pet_id' => $pet->id]) }}" class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[40px]">
            <i class="fas fa-folder-open" aria-hidden="true"></i> Documentos
        </a>
    </x-slot:actions>
</x-portal.page-header>

<section class="portal-card p-5 sm:p-6 mb-6 portal-fade-in" aria-label="Resumo vacinal e filtros">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="portal-display text-lg font-semibold text-[#163026]">Situação Vacinal</h2>
            <p class="text-xs text-[#5C6760] mt-0.5">Apenas registros autorizados e liberados pela clínica são exibidos no portal.</p>
        </div>

        <div class="grid grid-cols-3 gap-2.5 text-center text-xs shrink-0">
            <div class="px-4 py-2.5 rounded-xl bg-[#E8EFEA] border border-[#C7DDD0]">
                <div class="portal-display text-lg font-bold text-[#1E4D3B] portal-tabular">{{ $vacSummary['counts']['up_to_date'] }}</div>
                <div class="font-semibold text-[#1E4D3B]">Em dia</div>
            </div>
            <div class="px-4 py-2.5 rounded-xl bg-[#E8F1F5] border border-[#C8DDE8]">
                <div class="portal-display text-lg font-bold text-[#1F546B] portal-tabular">{{ $vacSummary['counts']['upcoming'] }}</div>
                <div class="font-semibold text-[#1F546B]">Próximas</div>
            </div>
            <div class="px-4 py-2.5 rounded-xl bg-[#FBEAEA] border border-[#F3CACA]">
                <div class="portal-display text-lg font-bold text-[#9B2C2C] portal-tabular">{{ $vacSummary['counts']['overdue'] }}</div>
                <div class="font-semibold text-[#9B2C2C]">Atrasadas</div>
            </div>
        </div>
    </div>

    <div class="flex items-center gap-2 flex-wrap mt-5 pt-4 border-t border-[#E4DCCE]" role="navigation" aria-label="Filtrar eventos clínicos">
        @foreach($filters as $key => $label)
            @php $active = ($selectedCategory ?? '') === $key; @endphp
            <a href="{{ route('portal.pets.health', array_filter(['id' => $pet->id, 'tipo' => $key ?: null])) }}"
               @if($active) aria-current="page" @endif
               class="inline-flex items-center justify-center px-3.5 min-h-[38px] rounded-full text-xs font-bold transition {{ $active ? 'bg-[#163026] text-white shadow-sm' : 'bg-[#F2ECE1] text-[#414B45] hover:bg-[#E4DCCE]' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
</section>

@if($timeline->isEmpty())
    <x-portal.empty-state
        icon="fa-notes-medical"
        title="Nenhum registro clínico publicado encontrado para este filtro"
        description="Apenas registros autorizados e liberados pela clínica são exibidos no portal."
    />
@else
    <div class="space-y-3.5">
        @foreach($timeline as $event)
            <article class="portal-card p-5 flex flex-col sm:flex-row sm:items-start gap-4 portal-fade-in">
                <div class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 bg-[#E8EFEA] text-[#163026]">
                    <i class="fas {{ $event['icon'] }} text-base" aria-hidden="true"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="portal-kicker">{{ $event['label'] }}</span>
                        <span class="text-xs font-semibold text-[#5C6760] portal-tabular">
                            {{ $event['date'] ? \Carbon\Carbon::parse($event['date'])->format('d/m/Y') : '-' }}
                        </span>
                    </div>
                    <h3 class="text-base font-bold text-[#163026] mt-1">{{ $event['title'] }}</h3>
                    @if(!empty($event['subtitle']))
                        <p class="text-xs text-[#5C6760] mt-0.5">{{ $event['subtitle'] }}</p>
                    @endif
                    @if(!empty($event['details']))
                        <p class="text-sm text-[#414B45] mt-2 line-clamp-3 leading-relaxed">{{ strip_tags((string) $event['details']) }}</p>
                    @endif
                    @if(!empty($event['meta']))
                        <x-portal.status-badge tone="neutral" class="mt-2.5">{{ $event['meta'] }}</x-portal.status-badge>
                    @endif
                </div>
                @if(!empty($event['action_url']))
                    <div class="shrink-0">
                        <a href="{{ $event['action_url'] }}"
                           @if(!empty($event['action_target'])) target="{{ $event['action_target'] }}" rel="noopener" @endif
                           class="portal-btn portal-btn-primary text-xs px-4 min-h-[40px]">
                            <span>{{ $event['action_label'] }}</span>
                            <i class="fas fa-arrow-right text-[10px]" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif
@endsection
