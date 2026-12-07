@php
    $pet = $healthCertificate->pet;
    $tutor = $pet?->tutors?->first();
    $vet = $healthCertificate->issuerVet;
    $vetCrmv = $vet?->formatted_crmv;
    $cnpjRaw = $branch?->cnpj ?? \App\Models\Setting::get('clinic.cnpj', '14.961.720/0001-28');
    $cnpjDigits = preg_replace('/\D/', '', (string) $cnpjRaw);
    $cnpj = ($cnpjDigits !== '' && !preg_match('/^0+$/', $cnpjDigits)) ? $cnpjRaw : '14.961.720/0001-28';
@endphp
@extends('layouts.print', [
    'title' => 'Certificado Sanitário / Atestado de Viagem',
    'subtitle' => 'Certificado nº ' . $healthCertificate->certificate_number . ' — ' . $healthCertificate->type_label,
    'docTitle' => 'Certificado Sanitário ' . $healthCertificate->certificate_number,
    'pdfUrl' => $pdfUrl ?? route('health-certificates.pdf', $healthCertificate),
    'backUrl' => $backUrl ?? route('health-certificates.show', $healthCertificate),
])

@section('content')
<div style="text-align: center; font-size: 9.5px; color: #555; margin-top: -8px; margin-bottom: 12px;">
    @if(!empty($branch))
        {{ implode(', ', array_filter([$branch->address, $branch->number])) }}
        @if($branch->neighborhood) — {{ $branch->neighborhood }} @endif
        @if($branch->city) — {{ $branch->city }}/{{ $branch->state }} @endif
        @if($branch->phone) • Tel: {{ $branch->phone }} @endif
    @endif
    @if($cnpj) • CNPJ: {{ $cnpj }} @endif
</div>

<div class="section-box">
    <div class="section-title">Dados do Animal e do Certificado</div>
    <div class="section-body">
        <table class="table-doc" style="margin-bottom: 0;">
            <tr>
                <th style="width: 22%;">Pet</th>
                <td style="width: 28%;"><strong>{{ $pet?->name ?? '-' }}</strong></td>
                <th style="width: 22%;">Espécie</th>
                <td style="width: 28%;">{{ $pet?->species_label ?? '-' }}</td>
            </tr>
            <tr>
                <th>Raça</th>
                <td>{{ $pet?->breed ?? '-' }}</td>
                <th>Sexo</th>
                <td>{{ $pet?->gender_label ?? '-' }}</td>
            </tr>
            <tr>
                <th>Data de Nascimento</th>
                <td>{{ $pet?->birth_date ? $pet->birth_date->format('d/m/Y') : '-' }}</td>
                <th>Microchip</th>
                <td>{{ $pet?->microchip_number ?: '-' }}</td>
            </tr>
            <tr>
                <th>Tutor / Proprietário</th>
                <td colspan="3"><strong>{{ $tutor?->name ?? '-' }}</strong></td>
            </tr>
            <tr>
                <th>Tipo do Certificado</th>
                <td>{{ $healthCertificate->type_label }}</td>
                <th>Destino</th>
                <td>{{ $healthCertificate->formatted_destination }}</td>
            </tr>
            <tr>
                <th>Data de Emissão</th>
                <td>{{ $healthCertificate->issue_date ? $healthCertificate->issue_date->format('d/m/Y') : '-' }}</td>
                <th>Validade</th>
                <td>{{ $healthCertificate->expiration_date ? $healthCertificate->expiration_date->format('d/m/Y') : 'Indeterminada' }}</td>
            </tr>
            <tr>
                <th>Situação</th>
                <td>{{ $healthCertificate->status_label }}</td>
                <th>Veterinário(a) Emissor(a)</th>
                <td>
                    <strong>{{ $vet?->name ?? '-' }}</strong>
                    @if($vetCrmv) — {{ $vetCrmv }} @endif
                </td>
            </tr>
        </table>
    </div>
</div>

@if($healthCertificate->clinical_notes)
<div class="section-box">
    <div class="section-title">Observações Clínicas</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.55;">
        {!! $healthCertificate->clinical_notes !!}
    </div>
</div>
@endif

@if($healthCertificate->notes)
<div class="section-box">
    <div class="section-title">Informações Adicionais</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.55;">
        {!! $healthCertificate->notes !!}
    </div>
</div>
@endif

@if($healthCertificate->is_export)
<div style="color: #856404; background: #fff3cd; border: 1px solid #ffeeba; padding: 8px 12px; border-radius: 4px; margin-bottom: 12px; font-size: 11px;">
    <strong>Certificado para Exportação (CITES)</strong> — Este documento atende aos requisitos sanitários para trânsito internacional.
</div>
@endif

<p style="margin-top: 16px; font-size: 11.5px; line-height: 1.6; text-align: justify;">
    Certifico que o animal acima identificado foi examinado e encontra-se aparentemente saudável,
    sem sinais clínicos de doenças infectocontagiosas passíveis de quarentena,
    estando apto para o fim a que se destina este documento.
</p>

<div class="signature-area" style="margin-top: 70px;">
    <div style="text-align: center;">
        <div class="signature-line" style="width: 280px; margin: 0 auto 6px;"></div>
        <div class="signature-name">{{ $vet?->name ?? 'Médico(a) Veterinário(a)' }}</div>
        <div class="signature-sub">
            Médico(a) Veterinário(a)
            @if($vetCrmv) — {{ $vetCrmv }} @endif
        </div>
        <div class="signature-sub">{{ branding_clinic_name() }}</div>
    </div>
</div>
@endsection
