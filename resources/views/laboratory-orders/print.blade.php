@extends('layouts.print', [
    'title' => 'Solicitação de Exames Veterinários',
    'subtitle' => 'Pedido Nº ' . $order->order_number . ' — Emitido em ' . ($order->order_date ? $order->order_date->format('d/m/Y') : now()->format('d/m/Y')),
    'pdfUrl' => $pdfUrl ?? null,
    'backUrl' => $backUrl ?? null,
    'docTitle' => 'Solicitação de Exames Veterinários - ' . $order->order_number,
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
    $tutorDoc = ($tutor?->cpf) ?: (($tutor?->rg) ?: '-');
    $tutorAddress = $tutor
        ? trim(implode(', ', array_filter([
            trim(($tutor->address ?? '') . ($tutor->number ? ', ' . $tutor->number : '')),
            $tutor->neighborhood ?? null,
            trim(($tutor->city ?? '') . ($tutor->state ? '/' . $tutor->state : '')),
        ])))
        : '';

    $branchAddress = '';
    $branchCnpjValid = false;
    if (!empty($branch)) {
        $parts = array_filter([
            trim(($branch->address ?? '') . ($branch->number ? ', ' . $branch->number : '')),
            $branch->neighborhood ?? null,
            trim(($branch->city ?? '') . ($branch->state ? '/' . $branch->state : '')),
        ]);
        $branchAddress = implode(' — ', $parts);
        $cnpjDigits = preg_replace('/\D/', '', (string) ($branch->cnpj ?? ''));
        $branchCnpjValid = $cnpjDigits !== '' && !preg_match('/^0+$/', $cnpjDigits);
    }

    $issueDate = $order->order_date ?? $order->created_at ?? now();
    $isUrgent = ($order->urgency ?? 'routine') === 'urgent';
    $secNum = 1;
@endphp

<style>
    .exam-urgency-banner {
        background: #fdecea;
        border: 1px solid #d9534f;
        color: #8b1e1a;
        padding: 5px 10px;
        font-size: 10.5px;
        font-weight: bold;
        text-align: center;
        letter-spacing: 0.6px;
        margin-bottom: 12px;
        border-radius: 3px;
        text-transform: uppercase;
    }
    .exam-meta-strip {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
        font-size: 10.5px;
        border: 1px solid #d5dbe0;
        background: #f8faf9;
    }
    .exam-meta-strip td {
        padding: 6px 10px;
        border-right: 1px solid #e0e5e9;
        vertical-align: top;
    }
    .exam-meta-strip td:last-child {
        border-right: none;
    }
    .exam-checkbox-box {
        display: inline-block;
        width: 11px;
        height: 11px;
        border: 1.2px solid #444;
        border-radius: 1px;
        vertical-align: middle;
    }
    .exam-prep-box {
        border: 1px solid #b8d4be;
        background: #f4faf5;
        border-radius: 4px;
        padding: 8px 12px;
        margin-bottom: 14px;
        page-break-inside: avoid;
    }
    .exam-prep-title {
        font-size: 10px;
        font-weight: bold;
        text-transform: uppercase;
        color: #215732;
        letter-spacing: 0.4px;
        margin-bottom: 3px;
    }
    .exam-hand-note {
        text-align: center;
        font-size: 9px;
        color: #555;
        margin-top: 14px;
        padding-top: 8px;
        border-top: 1px dashed #ccc;
    }
</style>

@if(!empty($branch) && ($branchAddress || $branch->phone || $branch->email || $branchCnpjValid))
<div style="text-align: center; font-size: 9.5px; color: #555; margin-top: -12px; margin-bottom: 12px;">
    @if($branchAddress) {{ $branchAddress }} @endif
    @if($branch->phone) • Tel: {{ $branch->phone }} @endif
    @if($branch->email) • {{ $branch->email }} @endif
    @if($branchCnpjValid) • CNPJ: {{ $branch->cnpj }} @endif
</div>
@endif

@if($isUrgent)
<div class="exam-urgency-banner">
    ★ SOLICITAÇÃO DE CARÁTER URGENTE ★
</div>
@endif

<table class="exam-meta-strip">
    <tr>
        <td style="width: 24%;">
            <span class="info-label">Nº do Pedido:</span><br>
            <strong style="font-size: 11.5px;">{{ $order->order_number }}</strong>
        </td>
        <td style="width: 22%;">
            <span class="info-label">Data de Emissão:</span><br>
            <strong>{{ $issueDate->format('d/m/Y') }}</strong>
        </td>
        <td style="width: 20%;">
            <span class="info-label">Caráter:</span><br>
            <span class="badge {{ $isUrgent ? 'badge-danger' : 'badge-info' }}">
                {{ $isUrgent ? 'Urgente' : 'Rotina' }}
            </span>
        </td>
        <td style="width: 34%;">
            <span class="info-label">Veterinário(a) Solicitante:</span><br>
            <strong>{{ $order->vet->name ?? '-' }}</strong>
            @if($order->vet?->crmv)
                <span style="font-size: 10px; color: #444;">— CRMV {{ $order->vet->crmv }}</span>
            @endif
        </td>
    </tr>
</table>

<div class="section-box">
    <div class="section-title">{{ $secNum++ }}. Identificação do Paciente e Tutor</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 30%;"><span class="info-label">Paciente:</span><br><strong style="font-size: 13px;">{{ $pet->name ?? '-' }}</strong></td>
                <td style="width: 28%;"><span class="info-label">Espécie / Raça:</span><br>{{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?: 'SRD' }}</td>
                <td style="width: 22%;"><span class="info-label">Sexo / Idade:</span><br>{{ $genderLabel }} | {{ $pet?->age ?: 'Não informada' }}</td>
                <td style="width: 20%;"><span class="info-label">Peso / Pelagem:</span><br>{{ $pet?->weight ? number_format((float) $pet->weight, 2, ',', '.') . ' kg' : '-' }}@if($pet?->color) • {{ $pet->color }}@endif</td>
            </tr>
            @if($pet?->microchip || $pet?->microchip_number)
            <tr>
                <td colspan="4" style="padding-top: 4px;">
                    <span class="info-label">Microchip:</span> {{ $pet->microchip ?: $pet->microchip_number }}
                </td>
            </tr>
            @endif
            <tr>
                <td colspan="2" style="padding-top: 8px;"><span class="info-label">Tutor / Responsável:</span><br><strong>{{ $pet?->tutors?->pluck('name')->join(', ') ?: '-' }}</strong></td>
                <td style="padding-top: 8px;"><span class="info-label">CPF / RG:</span><br>{{ $tutorDoc }}</td>
                <td style="padding-top: 8px;"><span class="info-label">Telefone:</span><br>{{ $tutor?->phone ?? '-' }}</td>
            </tr>
            @if($tutorAddress !== '')
            <tr>
                <td colspan="4" style="padding-top: 4px;">
                    <span class="info-label">Endereço:</span> {{ $tutorAddress }}
                </td>
            </tr>
            @endif
        </table>
    </div>
</div>

@if(!empty($order->clinical_indication))
<div class="section-box">
    <div class="section-title">{{ $secNum++ }}. Indicação Clínica / Suspeita Diagnóstica</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.5;">
        {!! nl2br(e($order->clinical_indication)) !!}
    </div>
</div>
@endif

<div class="section-box">
    <div class="section-title">{{ $secNum++ }}. Exames Solicitados ({{ $order->tests->count() }} {{ $order->tests->count() === 1 ? 'exame' : 'exames' }})</div>
    <div class="section-body" style="padding: 8px 12px;">
        @if($order->tests->count() > 0)
        <table class="table-doc">
            <thead>
                <tr>
                    <th style="width: 6%; text-align: center;">OK</th>
                    <th style="width: 7%; text-align: center;">Item</th>
                    <th style="width: 50%;">Exame Solicitado</th>
                    <th style="width: 37%;">Material / Região / Observações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->tests as $idx => $test)
                <tr>
                    <td style="text-align: center;"><span class="exam-checkbox-box"></span></td>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $test->test_name }}</strong>
                        @if($test->test_code)<small style="color: #666;">({{ $test->test_code }})</small>@endif
                    </td>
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

@if(!empty($order->fasting_instructions))
<div class="exam-prep-box">
    <div class="exam-prep-title">Orientações de Preparo / Jejum ao Tutor</div>
    <div style="font-size: 11px; color: #1b3a24;">{{ $order->fasting_instructions }}</div>
</div>
@endif

@if(!empty($order->notes))
<div class="section-box">
    <div class="section-title">{{ $secNum++ }}. Observações Clínicas / Medicações em Uso</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.5;">
        {!! strip_tags($order->notes, '<p><br><b><strong><i><em><u><ul><ol><li><h3><h4>') !!}
    </div>
</div>
@endif

<div class="signature-area" style="margin-top: 34px;">
    <table class="signature-table">
        <tr>
            <td style="width: 100%; text-align: center;">
                <div style="font-size: 10.5px; color: #333; margin-bottom: 34px;">
                    {{ ($branch?->city ? $branch->city . ($branch->state ? '/' . $branch->state : '') . ', ' : '') . $issueDate->format('d/m/Y') }}
                </div>
                <div class="signature-line" style="width: 290px; margin: 0 auto 6px;"></div>
                <div class="signature-name">{{ $order->vet->name ?? 'Médico(a) Veterinário(a) Solicitante' }}</div>
                <div class="signature-sub">
                    Médico(a) Veterinário(a) Solicitante
                    @if($order->vet?->crmv) — CRMV {{ $order->vet->crmv }} @endif
                </div>
                <div class="signature-sub" style="margin-top: 2px;">{{ branding_clinic_name() }}</div>
                <div style="font-size: 8.5px; color: #777; margin-top: 4px;">(Assinatura e Carimbo do Médico Veterinário)</div>
            </td>
        </tr>
    </table>
</div>

<div class="exam-hand-note">
    Documento emitido para entrega em mãos ao tutor. Apresente esta solicitação impressa no laboratório ou serviço de diagnóstico veterinário de sua preferência.
</div>
@endsection
