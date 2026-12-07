@extends('layouts.print', [
    'title' => $title ?? 'Relatório de Vacinas, Vermífugos e Antiparasitários',
    'subtitle' => $periodSubtitle ?? 'Listagem Geral Preventiva',
    'pdfUrl' => $pdfUrl ?? null,
    'backUrl' => $backUrl ?? null,
    'docTitle' => 'Relatório Preventivo',
    'pageOrientation' => 'landscape',
])

@section('content')
@php
    $countVaccines = $vaccinations->filter(fn($v) => ($v->record_type ?? 'vaccine') === 'vaccine')->count();
    $countDewormers = $vaccinations->filter(fn($v) => ($v->record_type ?? 'vaccine') === 'dewormer')->count();
    $countAntiparasitics = $vaccinations->filter(fn($v) => ($v->record_type ?? 'vaccine') === 'antiparasitic')->count();
@endphp
<div class="section-box">
    <div class="section-title">Resumo do Relatório</div>
    <div class="section-body">
        <p style="margin: 0;">
            <strong>Total Listado:</strong> {{ $vaccinations->count() }} registro(s)
            &nbsp;|&nbsp; <strong>Vacinas:</strong> {{ $countVaccines }}
            &nbsp;|&nbsp; <strong>Vermífugos:</strong> {{ $countDewormers }}
            &nbsp;|&nbsp; <strong>Antiparasitários:</strong> {{ $countAntiparasitics }}
        </p>
    </div>
</div>

<div class="section-box">
    <div class="section-title">Relação de Registros</div>
    <div class="section-body" style="padding: 0 10px;">
        <table class="table-doc">
            <thead>
                <tr>
                    <th style="width: 9%;">Data / Prev.</th>
                    <th style="width: 11%;">Classificação</th>
                    <th style="width: 16%;">Paciente</th>
                    <th style="width: 15%;">Tutor</th>
                    <th style="width: 19%;">Produto / Lab. / Princ. Ativo</th>
                    <th style="width: 9%;">Situação</th>
                    <th style="width: 8%;">Lote</th>
                    <th style="width: 8%;">Próx. Dose</th>
                    <th style="width: 11%;">Veterinário</th>
                </tr>
            </thead>
            <tbody>
                @forelse($vaccinations as $vax)
                <tr>
                    <td>{{ $vax->date ? $vax->date->format('d/m/Y') : ($vax->scheduled_date ? 'Prev: ' . $vax->scheduled_date->format('d/m/Y') : '-') }}</td>
                    <td><strong>{{ $vax->record_type_label }}</strong></td>
                    <td><strong>{{ $vax->pet->name ?? '-' }}</strong> <small>({{ $vax->pet->breed ?? 'SRD' }})</small></td>
                    <td>{{ $vax->pet?->tutors?->pluck('name')->join(', ') ?: '-' }}</td>
                    <td>
                        <strong>{{ $vax->vaccine ?? '-' }}</strong>
                        @if($vax->active_ingredient)<br><small>{{ $vax->active_ingredient }}</small>
                        @elseif($vax->laboratory ?? $vax->manufacturer)<br><small>{{ $vax->laboratory ?? $vax->manufacturer }}</small>@endif
                    </td>
                    <td>{{ $vax->status_label }}</td>
                    <td>{{ $vax->batch ?? $vax->lot ?? '-' }}</td>
                    <td>{{ $vax->next_date ? $vax->next_date->format('d/m/Y') : '-' }}</td>
                    <td>{{ $vax->vet->name ?? '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center" style="color: #777;">Nenhum registro encontrado para os filtros selecionados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
