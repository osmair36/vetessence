@extends('layouts.adminlte', ['title' => 'Editar Controle Parasitário'])

@section('content')
@php
    $isScheduled = ($parasiteControl->status ?? 'applied') === 'scheduled';
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('parasite-controls.index'), $parasiteControl->pet_id, 'card-parasitario');
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-edit mr-1"></i> Editar Controle Parasitário
            @if($isScheduled)
                <span class="badge badge-info ml-2">Aplicação Planejada</span>
            @elseif(($parasiteControl->status ?? 'applied') === 'cancelled')
                <span class="badge badge-secondary ml-2">Cancelada</span>
            @else
                <span class="badge badge-success ml-2">Realizada</span>
            @endif
        </h3>
        <div class="card-tools">
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <form action="{{ route('parasite-controls.update', $parasiteControl) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="pet_id">Pet *</label>
                        <x-tom-select name="pet_id" id="pet_id" :value="old('pet_id', $parasiteControl->pet_id)" required>
                            @foreach($pets as $pet)
                                <option value="{{ $pet->id }}" {{ old('pet_id', $parasiteControl->pet_id) == $pet->id ? 'selected' : '' }}>{{ $pet->name }} - {{ $pet->tutors->first()->name ?? 'Sem tutor' }}</option>
                            @endforeach
                        </x-tom-select>
                        @error('pet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_id">Produto Cadastrado (opcional)</label>
                        <select name="product_id" id="product_id" class="form-control @error('product_id') is-invalid @enderror">
                            <option value="">— Selecionar do cadastro —</option>
                            @foreach(($products ?? []) as $prod)
                                <option value="{{ $prod->id }}" data-name="{{ $prod->name }}" data-active-ingredient="{{ $prod->active_ingredient ?? '' }}" {{ old('product_id', $parasiteControl->product_id) == $prod->id ? 'selected' : '' }}>
                                    {{ $prod->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('product_id')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_name">Nome do Produto *</label>
                        <input type="text" name="product_name" id="product_name" class="form-control @error('product_name') is-invalid @enderror" value="{{ old('product_name', $parasiteControl->product_name) }}" required>
                        @error('product_name')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="type">Tipo *</label>
                        <select name="type" id="type" class="form-control @error('type') is-invalid @enderror" required>
                            <option value="flea" {{ old('type', $parasiteControl->type) == 'flea' ? 'selected' : '' }}>Pulga</option>
                            <option value="tick" {{ old('type', $parasiteControl->type) == 'tick' ? 'selected' : '' }}>Carrapato</option>
                            <option value="heartworm" {{ old('type', $parasiteControl->type) == 'heartworm' ? 'selected' : '' }}>Verme do Coração</option>
                            <option value="intestinal" {{ old('type', $parasiteControl->type) == 'intestinal' ? 'selected' : '' }}>Vermífugo</option>
                            <option value="combination" {{ old('type', $parasiteControl->type) == 'combination' ? 'selected' : '' }}>Combinado</option>
                        </select>
                        @error('type')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="active_ingredient">Princípio Ativo</label>
                        <input type="text" name="active_ingredient" id="active_ingredient" class="form-control @error('active_ingredient') is-invalid @enderror" value="{{ old('active_ingredient', $parasiteControl->active_ingredient) }}">
                        @error('active_ingredient')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="dose">Dosagem</label>
                        <input type="text" name="dose" id="dose" class="form-control @error('dose') is-invalid @enderror" value="{{ old('dose', $parasiteControl->dose) }}">
                        @error('dose')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="row">
                @if($isScheduled)
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="scheduled_date">Data Prevista *</label>
                        <input type="date" name="scheduled_date" id="scheduled_date" class="form-control @error('scheduled_date') is-invalid @enderror" value="{{ old('scheduled_date', $parasiteControl->scheduled_date?->format('Y-m-d')) }}" required>
                        @error('scheduled_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                @else
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="application_date">Data Aplicação *</label>
                        <input type="date" name="application_date" id="application_date" class="form-control @error('application_date') is-invalid @enderror" value="{{ old('application_date', $parasiteControl->application_date?->format('Y-m-d')) }}" required>
                        @error('application_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                @endif
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="next_due_date">Próxima Aplicação / Vencimento</label>
                        <input type="date" name="next_due_date" id="next_due_date" class="form-control @error('next_due_date') is-invalid @enderror" value="{{ old('next_due_date', $parasiteControl->next_due_date?->format('Y-m-d') ?? '') }}">
                        <input type="hidden" name="next_due_date_manual" id="next_due_date_manual" value="{{ old('next_due_date_manual', $parasiteControl->next_due_date ? '1' : '0') }}">
                        <small id="pc_schedule_feedback" class="form-text mt-1"></small>
                        @error('next_due_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="batch">Lote</label>
                        <input type="text" name="batch" id="batch" class="form-control @error('batch') is-invalid @enderror" value="{{ old('batch', $parasiteControl->batch) }}">
                        @error('batch')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="vet_id">Veterinário @if(!$isScheduled && $parasiteControl->vet_id)*@endif</label>
                        <x-tom-select name="vet_id" id="vet_id" :value="old('vet_id', $parasiteControl->vet_id)">
                            @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}" {{ old('vet_id', $parasiteControl->vet_id) == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                            @endforeach
                        </x-tom-select>
                        @error('vet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="notes">Observações</label>
                <textarea name="notes" id="notes" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror">{!! old('notes', $parasiteControl->notes) !!}</textarea>
                @error('notes')<span class="invalid-feedback">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Atualizar</button>
        </div>
    </form>
</div>
@if(!$isScheduled)
@include('partials.application-schedule-script', [
    'scheduleConfig' => [
        'context' => 'parasite_control',
        'excludeId' => $parasiteControl->id,
        'petSelector' => '#pet_id',
        'productSelector' => '#product_id',
        'itemNameSelector' => '#product_name',
        'activeIngredientSelector' => '#active_ingredient',
        'doseSelector' => '#dose',
        'applicationDateSelector' => '#application_date',
        'nextDateSelector' => '#next_due_date',
        'manualFlagSelector' => '#next_due_date_manual',
        'feedbackSelector' => '#pc_schedule_feedback',
        'initiallyManual' => (bool) old('next_due_date', $parasiteControl->next_due_date),
    ],
])
@endif
@endsection
