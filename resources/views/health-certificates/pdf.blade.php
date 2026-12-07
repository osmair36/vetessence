@php
    $pet = $healthCertificate->pet;
    $tutor = $pet?->tutors?->first();
    $vet = $healthCertificate->issuerVet;
    $vetCrmv = $vet?->formatted_crmv;
    $cnpjRaw = ($branch ?? null)?->cnpj ?? \App\Models\Setting::get('clinic.cnpj', '14.961.720/0001-28');
    $cnpjDigits = preg_replace('/\D/', '', (string) $cnpjRaw);
    $cnpj = ($cnpjDigits !== '' && !preg_match('/^0+$/', $cnpjDigits)) ? $cnpjRaw : '14.961.720/0001-28';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Certificado Sanitário - {{ $healthCertificate->certificate_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #333; }
        .clinic-sub { text-align: center; font-size: 10px; color: #555; margin-top: -8px; margin-bottom: 12px; }
        .cert-number { font-size: 15px; font-weight: bold; text-align: center; margin: 12px 0; }
        .info-table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        .info-table td, .info-table th { border: 1px solid #ddd; padding: 7px 10px; text-align: left; }
        .info-table th { background: #f5f5f5; width: 22%; }
        .notes { margin: 16px 0; padding: 12px 14px; background: #f9f9f9; border-left: 4px solid #1E7E34; }
        .footer { margin-top: 35px; text-align: center; font-size: 10px; color: #777; border-top: 1px solid #ddd; padding-top: 10px; }
        .signature { margin-top: 70px; text-align: center; }
        .signature-line { border-top: 1px solid #333; width: 270px; margin: 0 auto 5px; padding-top: 6px; text-align: center; }
    </style>
</head>
<body>
    <x-report-header title="Certificado Sanitário / Atestado de Viagem" subtitle="Atestado de Saúde Animal — {{ $healthCertificate->type_label }}" />

    <div class="clinic-sub">
        @if(!empty($branch))
            {{ implode(', ', array_filter([$branch->address, $branch->number])) }}
            @if($branch->neighborhood) — {{ $branch->neighborhood }} @endif
            @if($branch->city) — {{ $branch->city }}/{{ $branch->state }} @endif
            @if($branch->phone) • Tel: {{ $branch->phone }} @endif
        @endif
        @if($cnpj) • CNPJ: {{ $cnpj }} @endif
    </div>

    <div class="cert-number">
        Certificado nº {{ $healthCertificate->certificate_number }}
    </div>

    <table class="info-table">
        <tr>
            <th>Pet</th>
            <td><strong>{{ $pet?->name ?? '-' }}</strong></td>
            <th>Espécie</th>
            <td>{{ $pet?->species_label ?? '-' }}</td>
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
            <th>Veterinário(a) Emissor(a)</th>
            <td colspan="3">
                <strong>{{ $vet?->name ?? '-' }}</strong>
                @if($vetCrmv) ({{ $vetCrmv }}) @endif
            </td>
        </tr>
    </table>

    @if($healthCertificate->clinical_notes)
    <div class="notes">
        <strong>Observações Clínicas:</strong><br>
        {!! $healthCertificate->clinical_notes !!}
    </div>
    @endif

    @if($healthCertificate->notes)
    <div class="notes">
        <strong>Informações Adicionais:</strong><br>
        {!! $healthCertificate->notes !!}
    </div>
    @endif

    @if($healthCertificate->is_export)
    <p style="color: #856404; background: #fff3cd; padding: 8px; border-radius: 3px;">
        <strong>Certificado para Exportação (CITES)</strong> — Este documento atende aos requisitos sanitários para trânsito internacional.
    </p>
    @endif

    <p style="margin-top: 18px; font-size: 11px; line-height: 1.55;">
        Certifico que o animal acima identificado foi examinado e encontra-se aparentemente saudável,
        sem sinais clínicos de doenças infectocontagiosas passíveis de quarentena,
        estando apto para o fim a que se destina este documento.
    </p>

    <div class="signature">
        <div class="signature-line">
            <strong>{{ $vet?->name ?? 'Médico(a) Veterinário(a)' }}</strong><br>
            Médico(a) Veterinário(a)@if($vetCrmv) — {{ $vetCrmv }}@endif
        </div>
    </div>

    <div class="footer">
        Documento gerado eletronicamente em {{ now()->format('d/m/Y H:i:s') }} — {{ branding('clinic_name', 'Amigo Bicho') }}
    </div>
</body>
</html>
