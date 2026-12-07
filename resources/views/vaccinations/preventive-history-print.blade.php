@extends('layouts.print', [
    'title' => $title ?? 'Histórico Preventivo Unificado',
    'subtitle' => $subtitle ?? ('Paciente: ' . $pet->name),
    'pdfUrl' => $pdfUrl ?? null,
    'backUrl' => $backUrl ?? null,
    'docTitle' => 'Histórico Preventivo - ' . $pet->name,
])

@section('content')
@php
    $genderLabel = match (strtolower((string) ($pet->gender ?? ''))) {
        'male', 'm', 'macho' => 'Macho',
        'female', 'f', 'femea', 'fêmea' => 'Fêmea',
        default => 'Não informado',
    };
@endphp

<div class="section-box">
    <div class="section-title">Dados de Identificação do Paciente e Tutor</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 25%;"><span class="info-label">Paciente:</span><br><strong style="font-size: 13px;">{{ $pet->name }}</strong></td>
                <td style="width: 25%;"><span class="info-label">Espécie / Raça:</span><br>{{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?: 'SRD' }}</td>
                <td style="width: 25%;"><span class="info-label">Sexo / Idade:</span><br>{{ $genderLabel }} | {{ $pet->age ?: '-' }}</td>
                <td style="width: 25%;"><span class="info-label">Peso / Microchip:</span><br>{{ $pet->weight ? number_format((float) $pet->weight, 2, ',', '.') . ' kg' : '-' }}@if($pet->microchip) / {{ $pet->microchip }}@endif</td>
            </tr>
            <tr>
                <td colspan="2" style="padding-top: 6px;"><span class="info-label">Tutor(es):</span><br><strong>{{ $pet->tutors->pluck('name')->join(', ') ?: '-' }}</strong></td>
                <td style="padding-top: 6px;"><span class="info-label">Telefone:</span><br>{{ $pet->tutors->first()?->phone ?? '-' }}</td>
                <td style="padding-top: 6px;"><span class="info-label">Total de Registros:</span><br><strong>{{ $records->count() }}</strong></td>
            </tr>
        </table>
    </div>
</div>

<div class="section-box">
    <div class="section-title">Registros Preventivos (Vacinas, Vermífugos e Antiparasitários)</div>
    <div class="section-body" style="padding: 0 10px;">
        <table class="table-doc">
            <thead>
                <tr>
                    <th style="width: 14%;">Classificação</th>
                    <th style="width: 24%;">Produto / Princípio Ativo</th>
                    <th style="width: 11%;">Situação</th>
                    <th style="width: 12%;">Data / Prevista</th>
                    <th style="width: 11%;">Próx. Dose</th>
                    <th style="width: 13%;">Dose / Lote</th>
                    <th style="width: 15%;">Veterinário</th>
                </tr>
            </thead>
            <tbody>
                @forelse($records as $rec)
                <tr>
                    <td>
                        <strong>{{ $rec->record_type_label }}</strong>
                        @if($rec->parasite_subtype_label && !$rec->is_vaccine)
                            <br><small style="color: #555;">{{ $rec->parasite_subtype_label }}</small>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $rec->vaccine }}</strong>
                        @if($rec->sequence_number && $rec->sequence_total)
                            <small>({{ $rec->sequence_number }}/{{ $rec->sequence_total }})</small>
                        @endif
                        @if($rec->active_ingredient)
                            <br><small style="color: #555;">{{ $rec->active_ingredient }}</small>
                        @elseif($rec->laboratory)
                            <br><small style="color: #555;">{{ $rec->laboratory }}</small>
                        @endif
                    </td>
                    <td>{{ $rec->status_label }}</td>
                    <td>{{ $rec->date ? $rec->date->format('d/m/Y') : ($rec->scheduled_date ? 'Prev.: ' . $rec->scheduled_date->format('d/m/Y') : '-') }}</td>
                    <td><strong>{{ $rec->next_date ? $rec->next_date->format('d/m/Y') : '-' }}</strong></td>
                    <td>{{ $rec->dose ?: '-' }} @if($rec->batch ?? $rec->lot)<br><small>Lote: {{ $rec->batch ?? $rec->lot }}</small>@endif</td>
                    <td>{{ $rec->vet->name ?? '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center" style="color: #777;">Nenhum registro preventivo encontrado para este animal.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
