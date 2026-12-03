@extends('layouts.print', [
    'title' => 'Termo de Consentimento - ' . $consentForm->consent_number,
    'subtitle' => 'Nº ' . $consentForm->consent_number . ' — ' . ($consentForm->template?->name ?? 'Termo Livre e Esclarecido'),
    'docTitle' => 'Termo de Consentimento ' . $consentForm->consent_number,
    'pdfUrl' => $pdfUrl ?? route('consent-forms.pdf', $consentForm),
    'backUrl' => $backUrl ?? null,
])

@section('content')
@php
    $render = app(\App\Services\ConsentRenderService::class);
    $pet = $consentForm->pet;
    $tutor = $consentForm->tutor ?? $pet?->tutors?->first();
    $vet = $consentForm->veterinarian;
    $genderLabel = match(strtolower((string) ($pet?->gender ?? ''))) {
        'male', 'm', 'macho' => 'Macho',
        'female', 'f', 'femea', 'fêmea' => 'Fêmea',
        default => 'Não informado',
    };
    // Usa EXCLUSIVAMENTE o snapshot salvo em signed_content para evitar duplicação e garantir imutabilidade.
    // Apenas se signed_content estiver vazio (registro legado), utiliza o conteúdo do modelo como fallback.
    $documentBody = trim((string) ($consentForm->signed_content ?? '')) !== ''
        ? $render->sanitizeHtml($consentForm->signed_content)
        : $render->sanitizeHtml($consentForm->template?->content ?? '');
@endphp

<div class="section-box">
    <div class="section-title">Dados do Paciente e Responsáveis</div>
    <div class="section-body">
        <table style="width: 100%; border: none; font-size: 11px;">
            <tr>
                <td style="width: 33%;"><span class="info-label">Termo Nº:</span><br><strong>{{ $consentForm->consent_number }}</strong></td>
                <td style="width: 33%;"><span class="info-label">Data de Emissão:</span><br>{{ $consentForm->created_at->format('d/m/Y H:i') }}</td>
                <td style="width: 34%;"><span class="info-label">Situação:</span><br>
                    <span class="badge {{ $consentForm->status === 'signed' ? 'badge-success' : 'badge-warning' }}">
                        {{ $consentForm->status === 'signed' ? 'ASSINADO' : ($consentForm->status === 'cancelled' ? 'CANCELADO' : 'RASCUNHO') }}
                    </span>
                </td>
            </tr>
            <tr>
                <td style="padding-top: 6px;"><span class="info-label">Paciente / Animal:</span><br><strong>{{ $pet->name ?? 'Não informado' }}</strong></td>
                <td style="padding-top: 6px;"><span class="info-label">Espécie / Raça:</span><br>{{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?: 'SRD' }}</td>
                <td style="padding-top: 6px;"><span class="info-label">Sexo / Idade:</span><br>{{ $genderLabel }} | {{ $pet?->age ?? '-' }}</td>
            </tr>
            <tr>
                <td style="padding-top: 6px;"><span class="info-label">Tutor / Responsável:</span><br><strong>{{ $consentForm->client_name ?: ($tutor?->name ?? 'Não informado') }}</strong></td>
                <td style="padding-top: 6px;"><span class="info-label">CPF / Documento:</span><br>{{ $consentForm->client_document ?: ($tutor?->cpf ?: ($tutor?->rg ?: 'Não informado')) }}</td>
                <td style="padding-top: 6px;"><span class="info-label">Telefone:</span><br>{{ $tutor?->phone ?? 'Não informado' }}</td>
            </tr>
            <tr>
                <td style="padding-top: 6px;"><span class="info-label">Médico(a) Veterinário(a):</span><br><strong>{{ $vet?->name ?? 'Não informado' }}</strong></td>
                <td style="padding-top: 6px;"><span class="info-label">CRMV:</span><br>{{ $vet?->crmv ? 'CRMV ' . $vet->crmv : '-' }}</td>
                <td style="padding-top: 6px;"><span class="info-label">Testemunha:</span><br>{{ $consentForm->witness?->name ?? '-' }}</td>
            </tr>
        </table>
    </div>
</div>

<div class="section-box">
    <div class="section-title">Termo de Esclarecimento e Autorização</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.65; text-align: justify;">
        @if($documentBody !== '')
            {!! $documentBody !!}
        @else
            <p>
                Por meio deste instrumento, eu, devidamente qualificado(a) acima como responsável pelo animal, declaro que fui plenamente informado(a) pelo(a) Médico(a) Veterinário(a) responsável sobre o estado clínico do animal, os procedimentos recomendados, seus potenciais riscos, benefícios e alternativas existentes.
            </p>
            <p style="margin-top: 8px;">
                Autorizo a equipe clínica e veterinária da <strong>{{ branding_clinic_name() }}</strong> a realizar os procedimentos e cuidados necessários para o bem-estar e tratamento do paciente.
            </p>
        @endif
    </div>
</div>

@if($consentForm->notes)
<div class="section-box">
    <div class="section-title">Observações Complementares</div>
    <div class="section-body" style="font-size: 11px; line-height: 1.5;">
        {!! $render->sanitizeHtml($consentForm->notes) !!}
    </div>
</div>
@endif

@if($consentForm->status === 'signed' && $consentForm->signed_at)
<div style="text-align: right; margin-top: 8px; margin-bottom: 18px; font-size: 10px; color: #555;">
    Documento assinado formalmente em: <strong>{{ $consentForm->signed_at->format('d/m/Y \à\s H:i') }}</strong>
</div>
@endif

<div class="signature-area" style="margin-top: 32px;">
    <table class="signature-table">
        <tr>
            <td style="width: 50%; text-align: center;">
                <div class="signature-line"></div>
                <div class="signature-name">{{ $consentForm->client_name ?: ($tutor?->name ?? 'Tutor / Responsável') }}</div>
                <div class="signature-sub">CPF/RG: {{ $consentForm->client_document ?: ($tutor?->cpf ?: '________________________') }}</div>
                <div class="signature-sub">Assinatura do Tutor / Responsável</div>
            </td>
            <td style="width: 50%; text-align: center;">
                <div class="signature-line"></div>
                <div class="signature-name">{{ $vet?->name ?? 'Médico(a) Veterinário(a)' }}</div>
                <div class="signature-sub">@if($vet?->crmv) CRMV {{ $vet->crmv }} @else CRMV ________________ @endif</div>
                <div class="signature-sub">Médico(a) Veterinário(a) Responsável</div>
            </td>
        </tr>
    </table>
</div>

@if($consentForm->witness)
<div class="signature-area" style="margin-top: 24px;">
    <table class="signature-table">
        <tr>
            <td style="width: 100%; text-align: center;">
                <div class="signature-line" style="width: 260px; margin: 0 auto 6px;"></div>
                <div class="signature-name">{{ $consentForm->witness->name }}</div>
                <div class="signature-sub">Testemunha</div>
            </td>
        </tr>
    </table>
</div>
@endif
@endsection
