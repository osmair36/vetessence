@extends('layouts.adminlte', ['title' => 'Novo Modelo de Termo'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Novo Modelo de Termo de Consentimento</h3>
        <div class="card-tools">
            <a href="{{ route('consent-templates.index') }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('consent-templates.store') }}" method="POST">
        @csrf
        <div class="card-body">
            @include('consent-templates._form-fields', ['consentTemplate' => null, 'variables' => $variables])
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ route('consent-templates.index') }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Modelo</button>
        </div>
    </form>
</div>
@endsection
