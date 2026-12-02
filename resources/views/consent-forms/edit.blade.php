@extends('layouts.adminlte', ['title' => 'Editar Termo de Consentimento'])

@section('content')
@php
    $isSigned = $consentForm->status === 'signed';
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('consent-forms.index'), $consentForm->pet_id);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Editar Termo — {{ $consentForm->consent_number }}</h3>
        <div class="card-tools">
            <a href="{{ route('consent-forms.print', $consentForm) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir
            </a>
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('consent-forms.update', $consentForm) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">
        <div class="card-body">
            @if($isSigned)
                <div class="alert alert-warning">
                    <i class="fas fa-lock mr-1"></i>
                    <strong>Documento já assinado:</strong> o texto original do termo está bloqueado para preservar o histórico jurídico. Apenas observações complementares podem ser atualizadas.
                </div>
            @endif
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="pet_id">Pet *</label>
                        @if($isSigned)
                            <input type="hidden" name="pet_id" value="{{ $consentForm->pet_id }}">
                            <input type="text" class="form-control" value="{{ $consentForm->pet->name ?? '-' }}" readonly>
                        @else
                            <x-tom-select name="pet_id" id="pet_id" :value="old('pet_id', $consentForm->pet_id)" required>
                                @foreach($pets as $pet)
                                    <option value="{{ $pet->id }}" {{ old('pet_id', $consentForm->pet_id) == $pet->id ? 'selected' : '' }}>{{ $pet->name }} - {{ $pet->tutors->first()->name ?? '' }}</option>
                                @endforeach
                            </x-tom-select>
                        @endif
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="consent_template_id">Modelo de Origem</label>
                        @if($isSigned)
                            <input type="hidden" name="consent_template_id" value="{{ $consentForm->consent_template_id }}">
                            <input type="text" class="form-control" value="{{ $consentForm->template->name ?? 'Personalizado' }}" readonly>
                        @else
                            <x-tom-select name="consent_template_id" id="consent_template_id" :value="old('consent_template_id', $consentForm->consent_template_id)">
                                @foreach($templates as $template)
                                    <option value="{{ $template->id }}" {{ old('consent_template_id', $consentForm->consent_template_id) == $template->id ? 'selected' : '' }}>{{ $template->name }}</option>
                                @endforeach
                            </x-tom-select>
                        @endif
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="veterinarian_id">Veterinário *</label>
                        <x-tom-select name="veterinarian_id" id="veterinarian_id" :value="old('veterinarian_id', $consentForm->veterinarian_id)" required>
                            @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}" {{ old('veterinarian_id', $consentForm->veterinarian_id) == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                            @endforeach
                        </x-tom-select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            @foreach(['draft' => 'Rascunho', 'signed' => 'Assinado', 'cancelled' => 'Cancelado'] as $val => $label)
                                <option value="{{ $val }}" {{ old('status', $consentForm->status) == $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="witness_id">Testemunha</label>
                        <x-tom-select name="witness_id" id="witness_id" :value="old('witness_id', $consentForm->witness_id)">
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" {{ old('witness_id', $consentForm->witness_id) == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                            @endforeach
                        </x-tom-select>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="client_name">Nome do Tutor (para assinatura) *</label>
                        <input type="text" name="client_name" id="client_name" class="form-control" value="{{ old('client_name', $consentForm->client_name) }}" required {{ $isSigned ? 'readonly' : '' }}>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="client_document">CPF/RG</label>
                        <input type="text" name="client_document" id="client_document" class="form-control" value="{{ old('client_document', $consentForm->client_document) }}" {{ $isSigned ? 'readonly' : '' }}>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="signed_content">Conteúdo do Termo</label>
                @if($isSigned)
                    <div class="p-3 bg-light rounded border" style="line-height: 1.65;">
                        {!! app(\App\Services\ConsentRenderService::class)->sanitizeHtml($consentForm->signed_content ?: $consentForm->template?->content) !!}
                    </div>
                @else
                    <textarea name="signed_content" id="signed_content" data-editor-height="340" rows="10" class="wysiwyg form-control @error('signed_content') is-invalid @enderror">{!! old('signed_content', $consentForm->signed_content) !!}</textarea>
                    @error('signed_content')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                @endif
            </div>
            <div class="form-group">
                <label for="notes">Observações</label>
                <textarea name="notes" id="notes" data-editor-height="150" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror">{!! old('notes', $consentForm->notes) !!}</textarea>
                @error('notes')<span class="invalid-feedback">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save mr-1"></i> Salvar
            </button>
        </div>
    </form>
</div>
@endsection
