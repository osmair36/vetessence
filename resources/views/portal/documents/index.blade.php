@extends('portal.layouts.app', ['title' => 'Documentos'])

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
            <i class="fas fa-folder-open" style="color: {{ $primary }}"></i>
            <span>Central de Documentos</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Laudos em PDF, receitas, certificados sanitários e comprovantes liberados pela clínica.</p>
    </div>
</div>

<form method="GET" action="{{ route('portal.documents.index') }}" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-6 grid grid-cols-1 sm:grid-cols-3 gap-3">
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Pet</label>
        <select name="pet_id" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
            <option value="">Todos os pets</option>
            @foreach($pets as $p)
                <option value="{{ $p->id }}" {{ $selectedPetId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Tipo de documento</label>
        <select name="tipo" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
            <option value="">Todos os tipos</option>
            <option value="exam" {{ $selectedType === 'exam' ? 'selected' : '' }}>Laudos / Exames PDF</option>
            <option value="prescription" {{ $selectedType === 'prescription' ? 'selected' : '' }}>Receitas</option>
            <option value="certificate" {{ $selectedType === 'certificate' ? 'selected' : '' }}>Certificados Sanitários / CVI</option>
            <option value="invoice" {{ $selectedType === 'invoice' ? 'selected' : '' }}>Faturas e Comprovantes</option>
        </select>
    </div>
    <div class="flex items-end">
        <a href="{{ route('portal.documents.index') }}" class="w-full text-center px-4 py-2 rounded-xl border border-gray-200 text-sm text-gray-600 hover:bg-gray-50">
            Limpar filtros
        </a>
    </div>
</form>

@if($documents->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-folder-open text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum documento disponível para os filtros selecionados.</p>
    </div>
@else
    <div class="space-y-3">
        @foreach($documents as $doc)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3.5 min-w-0">
                    <div class="w-11 h-11 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas {{ $doc['icon'] }} text-lg" style="color: {{ $primary }}"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-xs font-semibold text-gray-600">{{ $doc['type_label'] }}</span>
                            <span class="text-xs text-gray-400">{{ $doc['pet_name'] }} &middot; {{ $doc['date'] ? \Carbon\Carbon::parse($doc['date'])->format('d/m/Y') : '-' }}</span>
                        </div>
                        <h3 class="text-sm sm:text-base font-bold text-gray-800 mt-1 truncate">{{ $doc['title'] }}</h3>
                        @if(!empty($doc['subtitle']))
                            <p class="text-xs text-gray-500 mt-0.5">{{ $doc['subtitle'] }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if(!empty($doc['view_url']))
                        <a href="{{ $doc['view_url'] }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-gray-700 text-xs font-semibold hover:bg-gray-50 transition">
                            <i class="fas fa-eye"></i> Visualizar
                        </a>
                    @endif
                    @if(!empty($doc['download_url']))
                        <a href="{{ $doc['download_url'] }}"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-white text-xs font-semibold hover:opacity-95 transition"
                           style="background: {{ $primary }}">
                            <i class="fas fa-download"></i> Baixar PDF
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
