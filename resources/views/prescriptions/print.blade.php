@extends('layouts.print', [
    'title' => $prescription->is_controlled ? 'Receituário de Controle Especial' : 'Receituário Veterinário',
    'subtitle' => ($prescription->prescription_number ?? ('Receita #' . $prescription->id)) . ' — Emitida em ' . (($prescription->prescription_date ?? $prescription->created_at)?->format('d/m/Y') ?? date('d/m/Y')),
    'docTitle' => ($prescription->is_controlled ? 'Receita Controle Especial ' : 'Receituário ') . ($prescription->prescription_number ?? $prescription->id),
    'pdfUrl' => $pdfUrl ?? null,
    'backUrl' => $backUrl ?? null,
])

@section('content')
@php
    $pet = $prescription->resolved_pet;
    $tutor = $prescription->resolved_tutor;
    $vet = $prescription->resolved_vet;
    $petSnap = is_array($prescription->pet_snapshot) ? $prescription->pet_snapshot : [];
    $tutorSnap = is_array($prescription->tutor_snapshot) ? $prescription->tutor_snapshot : [];

    $petName = $petSnap['name'] ?? $pet?->name ?? 'Não informado';
    $petSpecies = ucfirst((string) ($petSnap['species'] ?? $pet?->species ?? '-'));
    $petBreed = ($petSnap['breed'] ?? $pet?->breed) ?: 'SRD';
    $petAge = $petSnap['age'] ?? $pet?->age ?? '-';
    $petWeight = $petSnap['weight'] ?? $pet?->weight;

    $tutorName = $tutorSnap['name'] ?? $tutor?->name ?? 'Não informado';
    $tutorDoc = ($tutorSnap['cpf'] ?? $tutor?->cpf) ?: (($tutorSnap['rg'] ?? $tutor?->rg) ?: '-');
    $tutorPhone = $tutorSnap['phone'] ?? $tutor?->phone ?? '-';
    $tutorAddress = $tutorSnap['address'] ?? ($tutor ? trim(implode(', ', array_filter([$tutor->address, $tutor->number, $tutor->neighborhood, $tutor->city]))) : '-');

    $branchAddress = '';
    if (!empty($branch)) {
        $branchAddress = implode(' — ', array_filter([
            trim(($branch->address ?? '') . ($branch->number ? ', ' . $branch->number : '')),
            $branch->neighborhood ?? null,
            trim(($branch->city ?? '') . ($branch->state ? '/' . $branch->state : '')),
        ]));
    }

    $items = ($prescription->relationLoaded('items') && $prescription->items->count() > 0)
        ? $prescription->items
        : collect([(object) [
            'display_header' => $prescription->medication,
            'quantity' => null,
            'route' => $prescription->route,
            'posology_text' => trim(implode(', ', array_filter([
                $prescription->dosage ? 'Administrar ' . trim($prescription->dosage . ' ' . ($prescription->unit ?? '')) : null,
                $prescription->route ? 'por via ' . $prescription->route : null,
                $prescription->frequency ?: null,
                $prescription->duration ? 'durante ' . $prescription->duration : null,
            ]))) . '.',
            'instructions' => $prescription->general_instructions ? null : strip_tags((string) $prescription->instructions),
        ]]);

    $issueDate = $prescription->prescription_date ?? $prescription->created_at ?? now();
    $vias = $prescription->is_controlled
        ? [
            '1ª VIA — RETENÇÃO DA FARMÁCIA / ESTABELECIMENTO',
            '2ª VIA — ORIENTAÇÃO AO TUTOR / PACIENTE',
        ]
        : [null];

    $qrSvg = null;
    if (!empty($prescription->verification_hash) && class_exists(\SimpleSoftwareIO\QrCode\Facades\QrCode::class)) {
        try {
            $qrSvg = \SimpleSoftwareIO\QrCode\Facades\QrCode::size(68)->generate($prescription->verify_url);
        } catch (\Throwable $e) {
            $qrSvg = null;
        }
    }
@endphp

<style>
    .rx-via-page { page-break-after: always; }
    .rx-via-page:last-child { page-break-after: auto; }
    .rx-via-banner {
        background: #fff3cd;
        border: 1px solid #d39e00;
        color: #7c5800;
        padding: 5px 10px;
        font-size: 10.5px;
        font-weight: bold;
        text-align: center;
        letter-spacing: 0.4px;
        margin-bottom: 10px;
        border-radius: 3px;
    }
    .rx-med-item {
        border-bottom: 1px dashed #d5d8dc;
        padding: 8px 4px;
        page-break-inside: avoid;
    }
    .rx-med-item:last-child { border-bottom: none; }
    .rx-med-head {
        display: table;
        width: 100%;
        margin-bottom: 3px;
    }
    .rx-med-name {
        display: table-cell;
        font-size: 12px;
        font-weight: bold;
        color: #111;
    }
    .rx-med-qty {
        display: table-cell;
        text-align: right;
        font-size: 11px;
        font-weight: bold;
        color: #333;
        white-space: nowrap;
    }
    .rx-med-route {
        font-size: 10px;
        font-weight: bold;
        text-transform: uppercase;
        color: #455e36;
        margin-bottom: 2px;
    }
    .rx-med-posology {
        font-size: 11px;
        color: #1f2937;
        line-height: 1.5;
    }
    .rx-med-obs {
        font-size: 10px;
        color: #555;
        font-style: italic;
        margin-top: 2px;
    }
    .rx-ctrl-grid {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
        font-size: 10px;
        page-break-inside: avoid;
    }
    .rx-ctrl-grid td {
        border: 1px solid #888;
        padding: 6px 8px;
        vertical-align: top;
        width: 50%;
    }
    .rx-ctrl-title {
        font-weight: bold;
        text-transform: uppercase;
        font-size: 9.5px;
        border-bottom: 1px solid #bbb;
        padding-bottom: 3px;
        margin-bottom: 5px;
        color: #222;
    }
    .rx-field-line {
        margin-bottom: 4px;
        line-height: 1.45;
    }
</style>

@foreach($vias as $viaIdx => $viaLabel)
<div class="{{ $prescription->is_controlled ? 'rx-via-page' : '' }}">
    @if($viaIdx > 0)
        <x-report-header title="Receituário de Controle Especial" subtitle="{{ ($prescription->prescription_number ?? ('Receita #' . $prescription->id)) . ' — Emitida em ' . $issueDate->format('d/m/Y') }}" />
    @endif

    @if(!empty($branch) && ($branchAddress || $branch->phone || $branch->cnpj))
    <div style="text-align: center; font-size: 9.5px; color: #555; margin-top: -8px; margin-bottom: 10px;">
        @if($branchAddress) {{ $branchAddress }} @endif
        @if($branch->phone) • Tel: {{ $branch->phone }} @endif
        @if($branch->cnpj) • CNPJ: {{ $branch->cnpj }} @endif
    </div>
    @endif

    @if($viaLabel)
        <div class="rx-via-banner">
            {{ $viaLabel }}
            @if($prescription->validity_days)
                &nbsp;|&nbsp; VALIDADE: {{ $prescription->validity_days }} DIAS A PARTIR DA EMISSÃO
            @endif
        </div>
    @endif

    <div class="section-box">
        <div class="section-title">Identificação do Paciente e Proprietário / Tutor</div>
        <div class="section-body">
            <table style="width: 100%; border: none; font-size: 11px;">
                <tr>
                    <td style="width: 30%;"><span class="info-label">Paciente:</span><br><strong style="font-size: 13px;">{{ $petName }}</strong></td>
                    <td style="width: 28%;"><span class="info-label">Espécie / Raça:</span><br>{{ $petSpecies }} / {{ $petBreed }}</td>
                    <td style="width: 22%;"><span class="info-label">Idade:</span><br>{{ $petAge }}</td>
                    <td style="width: 20%;"><span class="info-label">Peso:</span><br>{{ $petWeight ? number_format((float) $petWeight, 2, ',', '.') . ' kg' : '-' }}</td>
                </tr>
                <tr>
                    <td colspan="2" style="padding-top: 6px;"><span class="info-label">Tutor / Proprietário:</span><br><strong>{{ $tutorName }}</strong></td>
                    <td style="padding-top: 6px;"><span class="info-label">CPF / RG:</span><br>{{ $tutorDoc }}</td>
                    <td style="padding-top: 6px;"><span class="info-label">Telefone:</span><br>{{ $tutorPhone }}</td>
                </tr>
                @if($prescription->is_controlled && $tutorAddress && $tutorAddress !== '-')
                <tr>
                    <td colspan="4" style="padding-top: 4px;"><span class="info-label">Endereço do Tutor:</span> {{ $tutorAddress }}</td>
                </tr>
                @endif
            </table>
        </div>
    </div>

    <div class="section-box">
        <div class="section-title">Prescrição Veterinária ({{ $items->count() }} {{ $items->count() === 1 ? 'item' : 'itens' }})</div>
        <div class="section-body" style="padding: 8px 12px;">
            @foreach($items as $i => $item)
                @php
                    $posologyText = method_exists($item, 'buildPosologyText')
                        ? $item->buildPosologyText()
                        : ($item->posology_text ?? '');
                @endphp
                <div class="rx-med-item">
                    @if(!empty($item->route))
                        <div class="rx-med-route">Uso {{ $item->route }}</div>
                    @endif
                    <div class="rx-med-head">
                        <div class="rx-med-name">{{ $i + 1 }}. {{ $item->display_header }}</div>
                        @if(!empty($item->quantity))
                            <div class="rx-med-qty">{{ $item->quantity }}</div>
                        @endif
                    </div>
                    @if($posologyText !== '')
                        <div class="rx-med-posology">{{ $posologyText }}</div>
                    @endif
                    @if(!empty($item->instructions))
                        <div class="rx-med-obs">Obs.: {{ $item->instructions }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    @if(!empty($prescription->general_instructions))
    <div class="section-box">
        <div class="section-title">Orientações Gerais do Tratamento</div>
        <div class="section-body" style="font-size: 11px; line-height: 1.55;">
            {!! strip_tags($prescription->general_instructions, '<p><br><b><strong><i><em><u><ul><ol><li>') !!}
        </div>
    </div>
    @endif

    @if($prescription->is_controlled)
    <table class="rx-ctrl-grid">
        <tr>
            <td>
                <div class="rx-ctrl-title">Identificação do Comprador</div>
                <div class="rx-field-line"><strong>Nome:</strong> {{ $prescription->buyer_name ?: '__________________________________________' }}</div>
                <div class="rx-field-line"><strong>Identidade / CPF:</strong> {{ $prescription->buyer_document ?: '______________________' }} &nbsp; <strong>Órgão:</strong> ________</div>
                <div class="rx-field-line"><strong>Endereço:</strong> {{ $prescription->buyer_address ?: '_______________________________________' }}</div>
                <div class="rx-field-line"><strong>Telefone:</strong> {{ $prescription->buyer_phone ?: '____________________' }}</div>
            </td>
            <td>
                <div class="rx-ctrl-title">Identificação do Fornecedor (Farmácia)</div>
                <div class="rx-field-line"><strong>Estabelecimento / CNPJ:</strong> ______________________________</div>
                <div class="rx-field-line"><strong>Data da Dispensação:</strong> ____/____/________</div>
                <div class="rx-field-line" style="margin-top: 18px; text-align: center;">
                    _________________________________________<br>
                    <span style="font-size: 9px; color: #555;">Assinatura e Carimbo do Farmacêutico</span>
                </div>
            </td>
        </tr>
    </table>
    @endif

    <div class="signature-area" style="margin-top: 28px;">
        <table style="width: 100%; border: none;">
            <tr>
                <td style="width: 22%; vertical-align: bottom; text-align: left;">
                    @if($qrSvg)
                        <div style="display: inline-block; text-align: center;">
                            {!! $qrSvg !!}
                            <div style="font-size: 8px; color: #555; margin-top: 2px;">Verificação digital</div>
                        </div>
                    @endif
                </td>
                <td style="width: 56%; text-align: center; vertical-align: bottom;">
                    <div style="font-size: 10px; color: #444; margin-bottom: 24px;">
                        {{ ($branch?->city ? $branch->city . ($branch->state ? '/' . $branch->state : '') . ', ' : '') . $issueDate->format('d/m/Y') }}
                    </div>
                    <div class="signature-line" style="width: 270px; margin: 0 auto 5px;"></div>
                    <div class="signature-name">{{ $vet?->name ?? 'Médico(a) Veterinário(a)' }}</div>
                    <div class="signature-sub">
                        Médico(a) Veterinário(a)
                        @if($vet?->crmv) — CRMV {{ $vet->crmv }} @endif
                    </div>
                    <div class="signature-sub">{{ branding_clinic_name() }}</div>
                </td>
                <td style="width: 22%; vertical-align: bottom; text-align: right; font-size: 8.5px; color: #666;">
                    @if(!empty($prescription->verification_hash))
                        Cód.: {{ substr($prescription->verification_hash, 0, 12) }}
                    @endif
                </td>
            </tr>
        </table>
    </div>
    <div style="text-align: center; font-size: 8.5px; color: #777; margin-top: 10px;">
        Documento sujeito à assinatura e carimbo do profissional responsável.
    </div>
</div>
@endforeach
@endsection
