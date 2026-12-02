@extends('layouts.adminlte', ['title' => 'Termo de Consentimento - ' . $consentForm->consent_number])

@section('content')
@php
    $backUrl = safe_return_to($returnTo ?? request('return_to'), route('consent-forms.index'), $consentForm->pet_id);
    $render = app(\App\Services\ConsentRenderService::class);
    $documentBody = trim((string) ($consentForm->signed_content ?? '')) !== ''
        ? $render->sanitizeHtml($consentForm->signed_content)
        : $render->sanitizeHtml($consentForm->template?->content ?? '');
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-file-signature mr-1"></i> Termo de Consentimento - {{ $consentForm->consent_number }}</h3>
                <div class="card-tools">
                    <a href="{{ route('consent-forms.print', $consentForm) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                        <i class="fas fa-print"></i> Imprimir
                    </a>
                    <a href="{{ route('consent-forms.pdf', $consentForm) }}" class="btn btn-outline-danger btn-sm mr-1">
                        <i class="fas fa-file-pdf"></i> Baixar PDF
                    </a>
                    <a href="{{ route('consent-forms.edit', $consentForm) }}" class="btn btn-primary btn-sm mr-1">
                        <i class="fas fa-edit"></i> Editar
                    </a>
                    <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                        <i class="fas fa-arrow-left"></i> Voltar
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="consent-document p-4 bg-white" style="border: 1px solid #dee2e6; border-radius: 4px;">
                    <x-report-header title="Termo de Consentimento Livre e Esclarecido" subtitle="Nº {{ $consentForm->consent_number }}" />

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Paciente:</strong> {{ $consentForm->pet->name ?? '-' }} ({{ ucfirst((string) ($consentForm->pet->species ?? '-')) }} / {{ $consentForm->pet->breed ?: 'SRD' }})</p>
                            <p class="mb-1"><strong>Tutor/Responsável:</strong> {{ $consentForm->client_name ?: ($consentForm->tutor->name ?? '-') }}</p>
                            @if($consentForm->client_document)
                                <p class="mb-1"><strong>CPF/RG:</strong> {{ $consentForm->client_document }}</p>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Médico Veterinário:</strong> {{ $consentForm->veterinarian->name ?? '-' }} @if($consentForm->veterinarian?->crmv)(CRMV {{ $consentForm->veterinarian->crmv }})@endif</p>
                            <p class="mb-1"><strong>Data:</strong> {{ $consentForm->created_at->format('d/m/Y H:i') }}</p>
                            <p class="mb-1">
                                <strong>Status:</strong>
                                <span class="badge badge-{{ $consentForm->status === 'signed' ? 'success' : ($consentForm->status === 'cancelled' ? 'danger' : 'warning') }}">
                                    {{ $consentForm->status === 'signed' ? 'Assinado' : ($consentForm->status === 'cancelled' ? 'Cancelado' : 'Rascunho') }}
                                </span>
                            </p>
                        </div>
                    </div>

                    <hr>

                    <div class="consent-content mb-4 p-3 bg-light rounded" style="line-height: 1.65; text-align: justify;">
                        @if($documentBody !== '')
                            {!! $documentBody !!}
                        @else
                            <p class="text-muted mb-0">Sem conteúdo registrado.</p>
                        @endif
                    </div>

                    @if($consentForm->notes)
                        <div class="mb-4">
                            <strong>Observações Complementares:</strong>
                            <div class="p-3 bg-light rounded mt-1">{!! $render->sanitizeHtml($consentForm->notes) !!}</div>
                        </div>
                    @endif

                    @if($consentForm->status === 'signed')
                    <hr>
                    <div class="row mt-4">
                        <div class="col-md-6 text-center">
                            <div class="border-top pt-2">
                                <p class="mb-0"><strong>{{ $consentForm->client_name ?? $consentForm->tutor->name ?? '___________________' }}</strong></p>
                                <p class="text-muted small">Tutor/Responsável</p>
                            </div>
                        </div>
                        <div class="col-md-6 text-center">
                            <div class="border-top pt-2">
                                <p class="mb-0"><strong>{{ $consentForm->veterinarian->name ?? '___________________' }}</strong></p>
                                <p class="text-muted small">Médico(a) Veterinário(a) @if($consentForm->veterinarian?->crmv)— CRMV {{ $consentForm->veterinarian->crmv }}@endif</p>
                            </div>
                        </div>
                    </div>
                    @if($consentForm->witness)
                    <div class="row mt-3">
                        <div class="col-md-6 offset-md-3 text-center">
                            <div class="border-top pt-2">
                                <p class="mb-0"><strong>{{ $consentForm->witness->name }}</strong></p>
                                <p class="text-muted small">Testemunha</p>
                            </div>
                        </div>
                    </div>
                    @endif
                    @if($consentForm->signed_at)
                    <div class="text-center mt-3">
                        <p class="text-muted small">Assinado em: {{ $consentForm->signed_at->format('d/m/Y H:i') }}</p>
                    </div>
                    @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
