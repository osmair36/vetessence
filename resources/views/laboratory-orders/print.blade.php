@extends('layouts.print', [
    'title' => 'Solicitação de Exames Laboratoriais',
    'subtitle' => 'Solicitação ' . $order->order_number . ' — Emitida em ' . ($order->order_date ? $order->order_date->format('d/m/Y') : now()->format('d/m/Y')),
    'pdfUrl' => $pdfUrl ?? null,
    'docTitle' => 'Solicitação de Exames - ' . $order->order_number,
])

@section('content')
@php
    $pet = $order->pet;
    $tutor = $pet?->tutors?->first();
    $genderLabel = match(strtolower((string) ($pet->gender ?? ''))) {
        'male', 'm', 'macho' => 'Macho',
        'female', 'f', 'femea', 'fêmea' => 'Fêmea',
        default => 'Não informado',
    };
    $branchAddress = '';
    if (!empty($branch)) {
        $parts = array_filter([
            trim(($branch->address ?? '') . ($branch->number ? ', ' . $branch->number : '')),
            $branch->neighborhood ?? null,
            trim(($branch->city ?? '') . ($branch->state ? '/' . $branch->state : '')),
        ]);
        $branchAddress = implode(' — ', $parts);
    }
@endphp

@if(!empty($branch) && ($branchAddress || $branch->phone || $branch->cnpj))
<div style="text-align: center; font-size: 9.5px; color: #555; margin-top: -10px; margin-bottom: 12px;">
    @if($branchAddress) {{ $branchAddress }} @endif
    @if($branch->phone) • Tel: {{ $branch->phone }} @endif
    @if($branch->cnpj) • CNPJ: {{ $branch->cnpj }} @endif
</div>
@endif

<div class="section-box">
    <div class="section-title">1. Identificação do Animal e Tutor</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 30%;"><span class="info-label">Paciente:</span><br><strong style="font-size: 13px;">{{ $pet->name ?? '-' }}</strong></td>
                <td style="width: 28%;"><span class="info-label">Espécie / Raça:</span><br>{{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?: 'SRD' }}</td>
                <td style="width: 22%;"><span class="info-label">Sexo / Idade:</span><br>{{ $genderLabel }} | {{ $pet?->age ?? '-' }}</td>
                <td style="width: 20%;"><span class="info-label">Peso / Microchip:</span><br>{{ $pet?->weight ? number_format((float) $pet->weight, 2, ',', '.') . ' kg' : '-' }} @if($pet?->microchip_number) / {{ $pet->microchip_number }} @endif</td>
            </tr>
            <tr>
                <td colspan="2" style="padding-top: 8px;"><span class="info-label">Tutor / Responsável:</span><br><strong>{{ $pet?->tutors?->pluck('name')->join(', ') ?: '-' }}</strong></td>
                <td style="padding-top: 8px;"><span class="info-label">Telefone:</span><br>{{ $tutor?->phone ?? '-' }}</td>
                <td style="padding-top: 8px;"><span class="info-label">CPF:</span><br>{{ $tutor?->cpf ?? '-' }}</td>
            </tr>
        </table>
    </div>
</div>

<div class="section-box">
    <div class="section-title">2. Dados da Solicitação</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 22%;"><span class="info-label">Nº Solicitação:</span><br><strong>{{ $order->order_number }}</strong></td>
                <td style="width: 22%;"><span class="info-label">Data da Solicitação:</span><br>{{ $order->order_date ? $order->order_date->format('d/m/Y') : '-' }}</td>
                <td style="width: 31%;"><span class="info-label">Veterinário Solicitante:</span><br><strong>{{ $order->vet->name ?? '-' }}</strong>@if($order->vet?->crmv)<br><span style="font-size: 10px; color: #555;">CRMV {{ $order->vet->crmv }}</span>@endif</td>
                <td style="width: 25%;">
                    @if(!empty($order->lab_name))
                        <span class="info-label">Laboratório de Destino:</span><br>{{ $order->lab_name }}
                    @else
                        <span class="info-label">Encaminhamento:</span><br>Laboratório Externo
                    @endif
                </td>
            </tr>
        </table>
    </div>
</div>

<div class="section-box">
    <div class="section-title">3. Relação dos Exames Solicitados</div>
    <div class="section-body" style="padding: 8px 12px;">
        @if($order->tests->count() > 0)
        <table class="table-doc">
            <thead>
                <tr>
                    <th style="width: 8%; text-align: center;">Item</th>
                    <th style="width: 52%;">Exame Solicitado</th>
                    <th style="width: 40%;">Observações / Material</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->tests as $idx => $test)
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td><strong>{{ $test->test_name }}</strong> @if($test->test_code)<small style="color: #666;">({{ $test->test_code }})</small>@endif</td>
                    <td>{{ $test->observations ?: '—' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p style="margin: 6px 0; color: #666;">Nenhum exame listado.</p>
        @endif
    </div>
</div>

@if($order->notes)
<div class="section-box">
    <div class="section-title">4. Observações Clínicas</div>
    <div class="section-body">
        {!! strip_tags($order->notes, '<p><br><b><strong><i><em><u><ul><ol><li><h3><h4>') !!}
    </div>
</div>
@endif

<div class="signature-area" style="margin-top: 40px;">
    <table class="signature-table">
        <tr>
            <td style="width: 100%; text-align: center;">
                <div class="signature-line" style="width: 280px; margin: 0 auto 6px;"></div>
                <div class="signature-name">{{ $order->vet->name ?? 'Médico Veterinário Solicitante' }}</div>
                <div class="signature-sub">
                    Médico(a) Veterinário(a) Solicitante
                    @if($order->vet?->crmv) — CRMV {{ $order->vet->crmv }} @endif
                </div>
                <div class="signature-sub" style="margin-top: 2px;">{{ branding_clinic_name() }}</div>
            </td>
        </tr>
    </table>
</div>
@endsection
