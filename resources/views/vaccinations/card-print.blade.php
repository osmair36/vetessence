@extends('layouts.print', [
    'title' => 'Carteira de Vacinação Veterinária',
    'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
    'pdfUrl' => $pdfUrl ?? null,
    'backUrl' => $backUrl ?? null,
    'docTitle' => 'Carteira de Vacinação - ' . $pet->name,
])

@section('content')
@php
    $genderLabel = match (strtolower((string) ($pet->gender ?? ''))) {
        'male', 'm', 'macho' => 'Macho',
        'female', 'f', 'femea', 'fêmea' => 'Fêmea',
        default => 'Não informado',
    };
    $primaryVet = $vaccinations->first()?->vet ?? $vaccinations->first()?->veterinarian;
@endphp
<div class="section-box">
    <div class="section-title">Dados de Identificação do Paciente e Tutor</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 25%;"><span class="info-label">Nome do Pet:</span> <br><strong style="font-size: 13px;">{{ $pet->name }}</strong></td>
                <td style="width: 25%;"><span class="info-label">Espécie / Raça:</span> <br>{{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?? 'SRD' }}</td>
                <td style="width: 25%;"><span class="info-label">Sexo / Idade:</span> <br>{{ $genderLabel }} | {{ $pet->age ?? '-' }}</td>
                <td style="width: 25%;"><span class="info-label">Microchip:</span> <br>{{ $pet->microchip ?? '-' }}</td>
            </tr>
            <tr>
                <td colspan="2" style="padding-top: 6px;"><span class="info-label">Tutor(es):</span> <br><strong>{{ $pet->tutors->pluck('name')->join(', ') ?: '-' }}</strong></td>
                <td style="padding-top: 6px;"><span class="info-label">Telefone:</span> <br>{{ $pet->tutors->first()?->phone ?? '-' }}</td>
                <td style="padding-top: 6px;"><span class="info-label">Peso Atual:</span> <br>{{ $pet->weight ? number_format((float) $pet->weight, 2, ',', '.') . ' kg' : '-' }}</td>
            </tr>
        </table>
    </div>
</div>

<div class="section-box">
    <div class="section-title">Registro de Imunizações e Vacinas Aplicadas</div>
    <div class="section-body" style="padding: 0 10px;">
        <table class="table-doc">
            <thead>
                <tr>
                    <th style="width: 22%;">Vacina / Imunizante</th>
                    <th style="width: 14%;">Data Aplicação</th>
                    <th style="width: 14%;">Próxima Dose</th>
                    <th style="width: 15%;">Lote / Laboratório</th>
                    <th style="width: 20%;">Veterinário Responsável</th>
                    <th style="width: 15%;">Rubrica / Visto</th>
                </tr>
            </thead>
            <tbody>
                @forelse($vaccinations as $vax)
                <tr>
                    <td>
                        <strong>{{ $vax->vaccine ?? '-' }}</strong>
                        @if($vax->dose)<br><small>{{ $vax->dose }}</small>@endif
                    </td>
                    <td>{{ $vax->date ? $vax->date->format('d/m/Y') : '-' }}</td>
                    <td><strong>{{ $vax->next_date ? $vax->next_date->format('d/m/Y') : '-' }}</strong></td>
                    <td>{{ $vax->batch ?? $vax->lot ?? '-' }} @if($vax->laboratory ?? $vax->manufacturer)<br><small>{{ $vax->laboratory ?? $vax->manufacturer }}</small>@endif</td>
                    <td>
                        {{ $vax->vet->name ?? $vax->veterinarian->name ?? '-' }}
                        @if($vax->vet?->crmv)<br><small>CRMV {{ $vax->vet->crmv }}</small>@endif
                    </td>
                    <td class="text-center" style="font-size: 9px; color: #888;">[ Assinado ]</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center" style="color: #777;">Nenhuma vacina registrada na carteira deste pet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="section-box" style="margin-top: 20px;">
    <div class="section-title">Observações Importantes sobre o Esquema Vacinal</div>
    <div class="section-body" style="font-size: 10px; color: #444; line-height: 1.5;">
        • Esta carteira apresenta exclusivamente imunizações classificadas como <strong>Vacina</strong> e efetivamente aplicadas.<br>
        • Mantenha a vacinação do seu animal rigorosamente em dia para garantir a proteção contra zoonoses e viroses graves.<br>
        • Em caso de dúvidas ou reações adversas pós-vacinais, contate imediatamente a equipe clínica da <strong>{{ branding_clinic_name() }}</strong>.
    </div>
</div>

<div class="signature-area">
    <table class="signature-table">
        <tr>
            <td style="width: 50%;">
                <div class="signature-line"></div>
                <div class="signature-name">{{ $pet->tutors->first()?->name ?? 'Tutor / Responsável' }}</div>
                <div class="signature-sub">Assinatura do Tutor</div>
            </td>
            <td style="width: 50%;">
                <div class="signature-line"></div>
                <div class="signature-name">{{ $primaryVet?->name ?? 'Médico(a) Veterinário(a) Responsável' }}</div>
                <div class="signature-sub">Médico(a) Veterinário(a)@if($primaryVet?->crmv) — CRMV {{ $primaryVet->crmv }}@endif</div>
            </td>
        </tr>
    </table>
</div>
@endsection
