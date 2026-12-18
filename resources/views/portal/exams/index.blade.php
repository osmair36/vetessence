@extends('portal.layouts.app', ['title' => 'Exames e Laudos'])

@section('content')
<x-portal.page-header
    kicker="Diagnóstico & Laudos"
    title="Exames e Resultados"
    subtitle="Consulte e baixe resultados e laudos em PDF liberados pela clínica."
    icon="fa-flask"
    :back-url="route('portal.dashboard')"
    back-label="Início"
>
    <x-slot:actions>
        @if(isset($pets) && $pets->count() > 1)
            <form method="GET" action="{{ route('portal.exams.index') }}">
                <label for="exams-pet-filter" class="sr-only">Filtrar por pet</label>
                <select id="exams-pet-filter" name="pet_id" class="portal-input py-2 text-sm min-h-[44px] w-auto min-w-[160px]" onchange="this.form.submit()">
                    <option value="">Todos os pets</option>
                    @foreach($pets as $p)
                        <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </x-slot:actions>
</x-portal.page-header>

@if(isset($examResults) && $examResults->isNotEmpty())
    <h2 class="portal-kicker mb-3.5">Laudos e Exames com PDF Liberados</h2>
    <div class="space-y-4 mb-8">
        @foreach($examResults as $er)
            <article class="portal-card p-5">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 mb-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="portal-display text-lg font-semibold text-[#163026]">{{ $er->exam_name }}</h3>
                            <x-portal.status-badge tone="info">{{ $er->category_label }}</x-portal.status-badge>
                        </div>
                        <p class="text-xs text-[#5C6760] mt-1">
                            Pet: <strong class="text-[#163026]">{{ $er->pet->name ?? '-' }}</strong>
                            @if($er->laboratory_name) &middot; Lab.: {{ $er->laboratory_name }} @endif
                            @if($er->requestingVet) &middot; Solicitante: {{ $er->requestingVet->name }} @endif
                        </p>
                    </div>
                    <div class="text-xs text-[#5C6760] sm:text-right portal-tabular">
                        <div>Realizado: {{ $er->exam_date ? $er->exam_date->format('d/m/Y') : '-' }}</div>
                        @if($er->result_date)
                            <div>Resultado: {{ $er->result_date->format('d/m/Y') }}</div>
                        @endif
                    </div>
                </div>

                @if($er->notes)
                    <p class="text-sm text-[#414B45] mb-3 leading-relaxed">{{ $er->notes }}</p>
                @endif

                @if($er->currentAttachments->isNotEmpty())
                    <div class="space-y-2 pt-3.5 border-t border-[#E4DCCE]">
                        @foreach($er->currentAttachments as $att)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3.5 rounded-xl bg-[#FAF8F4] border border-[#E4DCCE]">
                                <div class="flex items-center gap-3 min-w-0">
                                    <i class="fas fa-file-pdf text-[#9B2C2C] text-lg shrink-0" aria-hidden="true"></i>
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-[#163026] truncate">{{ $att->original_name }}</div>
                                        <div class="text-xs text-[#5C6760] portal-tabular">{{ $att->formatted_size }}</div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="{{ route('portal.exams.attachments.view', $att->id) }}" target="_blank" rel="noopener"
                                       class="portal-btn portal-btn-outline text-xs px-3.5 min-h-[44px]">
                                        <i class="fas fa-eye" aria-hidden="true"></i> Visualizar
                                    </a>
                                    <a href="{{ route('portal.exams.attachments.download', $att->id) }}"
                                       class="portal-btn portal-btn-primary text-xs px-3.5 min-h-[44px]">
                                        <i class="fas fa-download" aria-hidden="true"></i> Baixar PDF
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </article>
        @endforeach
    </div>
    @if(method_exists($examResults, 'links'))
        <div class="mt-4 mb-8">{{ $examResults->links() }}</div>
    @endif
@endif

@if($exams->isNotEmpty())
    @if(isset($examResults) && $examResults->isNotEmpty())
        <h2 class="portal-kicker mb-3.5">Outros Exames Registrados</h2>
    @endif
    <div class="space-y-4">
        @foreach($exams as $e)
            <article class="portal-card p-5">
                <div class="flex justify-between items-start gap-2 mb-2">
                    <h3 class="portal-display text-lg font-semibold text-[#163026]">{{ $e->pet->name ?? '-' }}</h3>
                    <span class="text-sm text-[#5C6760] portal-tabular">{{ ($e->result_date ?? $e->requested_date) ? ($e->result_date ?? $e->requested_date)->format('d/m/Y') : '-' }}</span>
                </div>
                <p class="text-sm font-semibold text-[#414B45]">{{ $e->type ?? $e->name ?? 'Exame' }}</p>
                @if($e->result)
                    <div class="mt-3 text-sm text-[#414B45] bg-[#FAF8F4] border border-[#E4DCCE] rounded-xl p-4">
                        <strong class="text-[#163026]">Resultado:</strong> {!! $e->result !!}
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif

@if((!isset($examResults) || $examResults->isEmpty()) && $exams->isEmpty())
    <x-portal.empty-state
        icon="fa-flask"
        title="Nenhum exame disponível no momento"
        description="Os laudos em PDF ficam visíveis aqui assim que forem liberados pela clínica."
    />
@endif
@endsection
