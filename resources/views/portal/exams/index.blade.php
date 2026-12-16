@extends('portal.layouts.app', ['title' => 'Exames e Laudos'])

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
            <i class="fas fa-flask" style="color: {{ $primary }}"></i>
            <span>Exames e Resultados</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">Consulte e baixe resultados e laudos em PDF liberados pela clínica.</p>
    </div>

    @if(isset($pets) && $pets->count() > 1)
        <form method="GET" action="{{ route('portal.exams.index') }}">
            <select name="pet_id" class="rounded-xl border border-gray-300 px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
                <option value="">Todos os pets</option>
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" {{ ($selectedPetId ?? null) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>
        </form>
    @endif
</div>

@if(isset($examResults) && $examResults->isNotEmpty())
    <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 mb-3">Laudos e Exames com PDF Liberados</h2>
    <div class="space-y-4 mb-8">
        @foreach($examResults as $er)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 mb-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base sm:text-lg font-bold text-gray-800">{{ $er->exam_name }}</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $er->category_label }}</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Pet: <strong>{{ $er->pet->name ?? '-' }}</strong>
                            @if($er->laboratory_name) &middot; Lab.: {{ $er->laboratory_name }} @endif
                            @if($er->requestingVet) &middot; Solicitante: {{ $er->requestingVet->name }} @endif
                        </p>
                    </div>
                    <div class="text-xs text-gray-500 sm:text-right">
                        <div>Realizado: {{ $er->exam_date ? $er->exam_date->format('d/m/Y') : '-' }}</div>
                        @if($er->result_date)
                            <div>Resultado: {{ $er->result_date->format('d/m/Y') }}</div>
                        @endif
                    </div>
                </div>

                @if($er->notes)
                    <p class="text-sm text-gray-600 mb-3">{{ $er->notes }}</p>
                @endif

                @if($er->currentAttachments->isNotEmpty())
                    <div class="space-y-2 pt-3 border-t border-gray-100">
                        @foreach($er->currentAttachments as $att)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-3 rounded-xl bg-gray-50">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <i class="fas fa-file-pdf text-red-600 text-lg shrink-0"></i>
                                    <div class="min-w-0">
                                        <div class="text-sm font-medium text-gray-800 truncate">{{ $att->original_name }}</div>
                                        <div class="text-xs text-gray-400">{{ $att->formatted_size }}</div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a href="{{ route('portal.exams.attachments.view', $att->id) }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-eye"></i> Visualizar
                                    </a>
                                    <a href="{{ route('portal.exams.attachments.download', $att->id) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-white text-xs font-semibold hover:opacity-95"
                                       style="background: {{ $primary }}">
                                        <i class="fas fa-download"></i> Baixar PDF
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if($exams->isNotEmpty())
    @if(isset($examResults) && $examResults->isNotEmpty())
        <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500 mb-3">Outros Exames Registrados</h2>
    @endif
    <div class="space-y-4">
        @foreach($exams as $e)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                <div class="flex justify-between items-start mb-2">
                    <h3 class="text-lg font-bold text-gray-800">{{ $e->pet->name ?? '-' }}</h3>
                    <span class="text-sm text-gray-500">{{ ($e->result_date ?? $e->requested_date) ? ($e->result_date ?? $e->requested_date)->format('d/m/Y') : '-' }}</span>
                </div>
                <p class="text-base text-gray-600 mt-1">{{ $e->type ?? $e->name ?? 'Exame' }}</p>
                @if($e->result)
                    <div class="mt-3 text-sm text-gray-700 bg-gray-50 rounded-xl p-4">
                        <strong>Resultado:</strong> {!! $e->result !!}
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if((!isset($examResults) || $examResults->isEmpty()) && $exams->isEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-flask text-4xl text-gray-300 mb-3"></i>
        <p class="text-gray-600 font-medium">Nenhum exame disponível no momento.</p>
        <p class="text-xs text-gray-400 mt-1">Os laudos em PDF ficam visíveis aqui assim que forem liberados pela clínica.</p>
    </div>
@endif
@endsection
