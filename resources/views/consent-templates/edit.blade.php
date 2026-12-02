@extends('layouts.adminlte', ['title' => 'Editar Modelo de Termo'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Editar Modelo — {{ $consentTemplate->name }}</h3>
        <div class="card-tools">
            <a href="{{ route('consent-templates.show', $consentTemplate) }}" class="btn btn-outline-info btn-sm mr-1">
                <i class="fas fa-eye"></i> Visualizar
            </a>
            <a href="{{ route('consent-templates.index') }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('consent-templates.update', $consentTemplate) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="alert alert-light border small mb-3">
                <i class="fas fa-shield-alt text-success mr-1"></i>
                Alterações neste modelo afetam apenas <strong>novos termos emitidos</strong>. Documentos já emitidos e assinados permanecem integralmente preservados.
            </div>
            @include('consent-templates._form-fields', ['consentTemplate' => $consentTemplate, 'variables' => $variables])
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ route('consent-templates.index') }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Alterações</button>
        </div>
    </form>
</div>
@endsection
