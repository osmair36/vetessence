@extends('layouts.adminlte', ['title' => 'Nova Receita'])

@section('content')
@php
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('prescriptions.index'), ($selectedPetId ?? request('pet_id')) ? (int) ($selectedPetId ?? request('pet_id')) : null);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-prescription mr-1"></i> Nova Receita Veterinária</h3>
        <div class="card-tools">
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <form action="{{ route('prescriptions.store') }}" method="POST">
        @csrf
        <div class="card-body">
            @include('prescriptions._form', ['prescription' => null])
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <div>
                <button type="submit" name="open_print" value="1" class="btn btn-outline-primary mr-1">
                    <i class="fas fa-print mr-1"></i> Salvar e Imprimir
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-1"></i> Salvar Receita
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
