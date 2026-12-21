@extends('portal.layouts.app', ['title' => 'Prontuários'])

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
            <i class="fas fa-notes-medical" style="color: {{ $primary }}" aria-hidden="true"></i>
            <span>Prontuário Eletrônico</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Histórico de atendimentos veterinários liberados para acompanhamento (somente leitura).</p>
    </div>

    @if(isset($pets) && $pets->count() > 1)
        <form method="GET" action="{{ route('portal.medical-records.index') }}" class="flex items-center gap-2">
            <label for="mr-pet-filter" class="sr-only">Filtrar prontuários por pet</label>
            <select id="mr-pet-filter" name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 min-h-[44px] text-sm bg-white" onchange="this.form.submit()">
                <option value="">Todos os pets</option>
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </form>
    @endif
</div>

@forelse($records as $r)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 mb-4">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 pb-3 border-b border-gray-100">
            <div>
                <h2 class="text-lg font-bold text-gray-800">{{ $r->pet->name ?? '-' }}</h2>
                <p class="text-xs text-gray-500 mt-0.5">
                    Profissional: <strong>{{ $r->vet->name ?? 'Equipe Veterinária' }}</strong>
                    @if($r->vet?->formatted_crmv) ({{ $r->vet->formatted_crmv }}) @endif
                </p>
            </div>
            <span class="text-xs font-medium text-gray-500">
                {{ ($r->date ?? $r->created_at)?->format('d/m/Y') }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4 text-sm">
            @if($r->chief_complaint)
                <div>
                    <span class="text-xs uppercase tracking-wide text-[#5C6760] block">Motivo da Consulta</span>
                    <p class="text-gray-700 mt-0.5">{{ strip_tags((string) $r->chief_complaint) }}</p>
                </div>
            @endif
            @if($r->diagnosis)
                <div>
                    <span class="text-xs uppercase tracking-wide text-[#5C6760] block">Diagnóstico / Avaliação</span>
                    <p class="text-gray-800 font-medium mt-0.5">{{ strip_tags((string) $r->diagnosis) }}</p>
                </div>
            @endif
            @if($r->treatment)
                <div class="sm:col-span-2">
                    <span class="text-xs uppercase tracking-wide text-[#5C6760] block">Conduta e Recomendações</span>
                    <p class="text-gray-700 mt-0.5">{{ strip_tags((string) $r->treatment) }}</p>
                </div>
            @endif
            @if($r->portal_summary)
                <div class="sm:col-span-2 p-3.5 rounded-xl bg-green-50 border border-green-100">
                    <span class="text-xs font-semibold uppercase tracking-wide text-green-700 block">Orientações ao Tutor</span>
                    <p class="text-green-900 mt-1">{{ $r->portal_summary }}</p>
                </div>
            @endif
            @if($r->return_date)
                <div class="sm:col-span-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold">
                        <i class="fas fa-calendar-alt" aria-hidden="true"></i> Retorno sugerido: {{ $r->return_date->format('d/m/Y') }}
                    </span>
                </div>
            @endif
        </div>
    </div>
@empty
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-notes-medical text-4xl text-gray-300 mb-3" aria-hidden="true"></i>
        <p class="text-gray-600 font-medium">Nenhum prontuário publicado encontrado.</p>
    </div>
@endforelse

@if(method_exists($records, 'links'))
    <div class="mt-6">{{ $records->links() }}</div>
@endif
@endsection
