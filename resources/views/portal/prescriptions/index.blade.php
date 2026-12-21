@extends('portal.layouts.app', ['title' => 'Receitas'])

@section('content')
@php($primary = branding('primary_color', '#455e36'))

<div class="mb-4">
    <a href="{{ route('portal.dashboard') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Início
    </a>
</div>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-prescription" style="color: {{ $primary }}" aria-hidden="true"></i>
            <span>Receitas e Prescrições</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Consulte e baixe suas receitas emitidas pelos médicos veterinários.</p>
    </div>

    @if(isset($pets) && $pets->count() > 1)
        <form method="GET" action="{{ route('portal.prescriptions.index') }}" class="flex items-center gap-2">
            <label for="rx-pet-filter" class="sr-only">Filtrar receitas por pet</label>
            <select id="rx-pet-filter" name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 min-h-[44px] text-sm bg-white" onchange="this.form.submit()">
                <option value="">Todos os pets</option>
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </form>
    @endif
</div>

@forelse($prescriptions as $p)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 mb-4">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-3 border-b border-gray-100">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-lg font-bold text-gray-800">{{ $p->resolved_pet->name ?? 'Pet' }}</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium {{ $p->is_controlled ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600' }}">
                        {{ $p->type_label }}
                    </span>
                </div>
                <p class="text-xs text-gray-500 mt-0.5">
                    Emitida em {{ ($p->prescription_date ?? $p->created_at)?->format('d/m/Y') }}
                    @if($p->resolved_vet) &middot; {{ $p->resolved_vet->name }} @if($p->resolved_vet->formatted_crmv) ({{ $p->resolved_vet->formatted_crmv }}) @endif @endif
                </p>
            </div>
            <a href="{{ route('portal.prescriptions.download', $p->id) }}"
               aria-label="Baixar PDF da receita de {{ $p->resolved_pet->name ?? 'Pet' }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl text-white text-xs font-semibold hover:opacity-95 transition shrink-0"
               style="background: {{ $primary }}">
                <i class="fas fa-file-pdf" aria-hidden="true"></i> Baixar PDF
            </a>
        </div>

        <div class="mt-3 text-sm text-gray-700 space-y-2">
            @if($p->relationLoaded('items') && $p->items->isNotEmpty())
                @foreach($p->items as $item)
                    <div class="p-3 rounded-xl bg-gray-50">
                        <p class="font-semibold text-gray-800">{{ $item->medication_name }}</p>
                        @if($item->generated_posology)
                            <p class="text-xs text-gray-600 mt-0.5">{{ $item->generated_posology }}</p>
                        @endif
                    </div>
                @endforeach
            @else
                <p class="font-medium text-gray-800">{{ $p->medication ?? 'Medicamento' }}</p>
                @if($p->dosage)
                    <p class="text-gray-600">{{ $p->dosage }} {{ $p->unit }} {{ $p->frequency }} {{ $p->duration }}</p>
                @endif
            @endif

            @if($p->general_instructions || $p->instructions)
                <p class="text-xs text-gray-600 pt-1"><strong>Orientações:</strong> {{ $p->general_instructions ?: $p->instructions }}</p>
            @endif
        </div>
    </div>
@empty
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-prescription text-4xl text-gray-300 mb-3" aria-hidden="true"></i>
        <p class="text-gray-600 font-medium">Nenhuma receita disponível no momento.</p>
    </div>
@endforelse
@endsection
