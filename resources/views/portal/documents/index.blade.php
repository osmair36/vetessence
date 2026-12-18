@extends('portal.layouts.app', ['title' => 'Documentos'])

@section('content')
<x-portal.page-header
    kicker="Arquivos Clínicos"
    title="Central de Documentos"
    subtitle="Laudos em PDF, receitas, certificados sanitários e comprovantes liberados pela clínica."
    icon="fa-folder-open"
    :back-url="route('portal.dashboard')"
    back-label="Início"
/>

<form method="GET" action="{{ route('portal.documents.index') }}" class="portal-card p-4 sm:p-5 mb-6 grid grid-cols-1 sm:grid-cols-3 gap-3.5">
    <div>
        <label for="doc-pet-filter" class="portal-label">Pet</label>
        <select id="doc-pet-filter" name="pet_id" class="portal-input text-sm min-h-[44px]" onchange="this.form.submit()">
            <option value="">Todos os pets</option>
            @foreach($pets as $p)
                <option value="{{ $p->id }}" {{ $selectedPetId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="doc-type-filter" class="portal-label">Tipo de documento</label>
        <select id="doc-type-filter" name="tipo" class="portal-input text-sm min-h-[44px]" onchange="this.form.submit()">
            <option value="">Todos os tipos</option>
            <option value="exam" {{ $selectedType === 'exam' ? 'selected' : '' }}>Laudos / Exames PDF</option>
            <option value="prescription" {{ $selectedType === 'prescription' ? 'selected' : '' }}>Receitas</option>
            <option value="certificate" {{ $selectedType === 'certificate' ? 'selected' : '' }}>Certificados Sanitários / CVI</option>
            <option value="invoice" {{ $selectedType === 'invoice' ? 'selected' : '' }}>Faturas e Comprovantes</option>
        </select>
    </div>
    <div class="flex items-end">
        <a href="{{ route('portal.documents.index') }}" class="portal-btn portal-btn-outline w-full text-sm">
            Limpar filtros
        </a>
    </div>
</form>

@if($documents->isEmpty())
    <x-portal.empty-state
        icon="fa-folder-open"
        title="Nenhum documento disponível"
        description="Nenhum documento disponível para os filtros selecionados."
    />
@else
    <div class="space-y-3">
        @foreach($documents as $doc)
            <article class="portal-card p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="w-11 h-11 rounded-2xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                        <i class="fas {{ $doc['icon'] }} text-base" aria-hidden="true"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <x-portal.status-badge tone="neutral">{{ $doc['type_label'] }}</x-portal.status-badge>
                            <span class="text-xs text-[#5C6760] portal-tabular">{{ $doc['pet_name'] }} &middot; {{ $doc['date'] ? \Carbon\Carbon::parse($doc['date'])->format('d/m/Y') : '-' }}</span>
                        </div>
                        <h2 class="text-sm sm:text-base font-bold text-[#163026] mt-1.5 truncate">{{ $doc['title'] }}</h2>
                        @if(!empty($doc['subtitle']))
                            <p class="text-xs text-[#5C6760] mt-0.5">{{ $doc['subtitle'] }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if(!empty($doc['view_url']))
                        <a href="{{ $doc['view_url'] }}" target="_blank" rel="noopener"
                           class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[44px]">
                            <i class="fas fa-eye" aria-hidden="true"></i> Visualizar
                        </a>
                    @endif
                    @if(!empty($doc['download_url']))
                        <a href="{{ $doc['download_url'] }}"
                           class="portal-btn portal-btn-primary text-xs px-3.5 min-h-[44px]">
                            <i class="fas fa-download" aria-hidden="true"></i> Baixar PDF
                        </a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
