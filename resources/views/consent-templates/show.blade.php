@extends('layouts.adminlte', ['title' => 'Modelo de Termo'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-file-signature mr-1"></i> {{ $consentTemplate->name }}</h3>
        <div class="card-tools">
            <a href="{{ route('consent-templates.edit', $consentTemplate) }}" class="btn btn-primary btn-sm mr-1">
                <i class="fas fa-edit"></i> Editar Modelo
            </a>
            <a href="{{ route('consent-templates.index') }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-4">
                <strong>Nome:</strong>
                <p>{{ $consentTemplate->name }}</p>
            </div>
            <div class="col-md-3">
                <strong>Categoria:</strong>
                <p>{{ ucfirst($consentTemplate->category ?? 'geral') }}</p>
            </div>
            <div class="col-md-2">
                <strong>Ativo:</strong>
                <p>
                    @if($consentTemplate->is_active)
                        <span class="badge badge-success">Sim</span>
                    @else
                        <span class="badge badge-secondary">Não</span>
                    @endif
                </p>
            </div>
            <div class="col-md-3">
                <strong>Termos emitidos:</strong>
                <p>{{ $consentTemplate->consentForms->count() }} termo(s)</p>
            </div>
        </div>
        @if($consentTemplate->description)
        <div class="row mt-2">
            <div class="col-md-12">
                <strong>Descrição:</strong>
                <p class="mb-2">{{ strip_tags($consentTemplate->description) }}</p>
            </div>
        </div>
        @endif
        @if($consentTemplate->content)
        <div class="row mt-3">
            <div class="col-md-12">
                <strong>Pré-visualização do Conteúdo do Modelo:</strong>
                <div class="p-4 bg-white rounded border mt-2" style="line-height: 1.65; text-align: justify;">
                    {!! app(\App\Services\ConsentRenderService::class)->sanitizeHtml($consentTemplate->content) !!}
                </div>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
