@extends('layouts.adminlte', ['title' => 'Editar Pacote'])

@section('content')
@php
    $selectedServiceIds = old('service_ids', collect($petShopPackage->normalized_services)->pluck('service_id')->all());
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Editar Pacote — {{ $petShopPackage->name }}</h3>
        <div class="card-tools">
            <a href="{{ route('pet-shop-packages.index') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <form action="{{ route('pet-shop-packages.update', $petShopPackage) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="row">
                <div class="col-md-5">
                    <div class="form-group">
                        <label>Nome *</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $petShopPackage->name) }}" required>
                        @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label>Tipo *</label>
                        <select name="type" class="form-control @error('type') is-invalid @enderror" required>
                            <option value="grooming" {{ old('type', $petShopPackage->type) == 'grooming' ? 'selected' : '' }}>Banho & Tosa</option>
                            @if(feature_enabled('boardings') || $petShopPackage->type !== 'grooming')
                                <option value="boarding" {{ old('type', $petShopPackage->type) == 'boarding' ? 'selected' : '' }}>Hotel</option>
                                <option value="both" {{ old('type', $petShopPackage->type) == 'both' ? 'selected' : '' }}>Ambos</option>
                            @endif
                        </select>
                        @error('type') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label>Frequência Padrão</label>
                        <select name="default_frequency" class="form-control">
                            <option value="">Livre</option>
                            <option value="weekly" {{ old('default_frequency', $petShopPackage->default_frequency) == 'weekly' ? 'selected' : '' }}>Semanal</option>
                            <option value="biweekly" {{ old('default_frequency', $petShopPackage->default_frequency) == 'biweekly' ? 'selected' : '' }}>Quinzenal</option>
                            <option value="monthly" {{ old('default_frequency', $petShopPackage->default_frequency) == 'monthly' ? 'selected' : '' }}>Mensal</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Unidade *</label>
                        <select name="branch_id" class="form-control @error('branch_id') is-invalid @enderror" required>
                            <option value="">Selecione</option>
                            @foreach(\App\Models\Branch::where('is_active', true)->get() as $b)
                                <option value="{{ $b->id }}" {{ old('branch_id', $petShopPackage->branch_id) == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                            @endforeach
                        </select>
                        @error('branch_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Preço Total (R$) *</label>
                        <input type="number" name="total_price" class="form-control" step="0.01" min="0" value="{{ old('total_price', $petShopPackage->total_price) }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Preço Original (R$) *</label>
                        <input type="number" name="original_price" class="form-control" step="0.01" min="0" value="{{ old('original_price', $petShopPackage->original_price) }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Validade (dias) *</label>
                        <input type="number" name="validity_days" class="form-control" min="1" value="{{ old('validity_days', $petShopPackage->validity_days) }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Qtd. de Sessões *</label>
                        <input type="number" name="max_uses" class="form-control" min="1" value="{{ old('max_uses', $petShopPackage->max_uses) }}" required>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Serviços incluídos no pacote</label>
                <div class="border rounded p-2 bg-light">
                    <div class="row">
                        @forelse(($services ?? []) as $svc)
                        <div class="col-md-4 mb-1">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}" class="custom-control-input" id="pkg_svc_{{ $svc->id }}"
                                       {{ in_array($svc->id, $selectedServiceIds) ? 'checked' : '' }}>
                                <label class="custom-control-label small" for="pkg_svc_{{ $svc->id }}">
                                    {{ $svc->name }} <span class="text-muted">(R$ {{ number_format($svc->price, 2, ',', '.') }})</span>
                                </label>
                            </div>
                        </div>
                        @empty
                        <div class="col-12 small text-muted">Nenhum serviço ativo cadastrado.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Descrição</label>
                <textarea name="description" class="form-control" rows="2">{{ old('description', $petShopPackage->description) }}</textarea>
            </div>
            <div class="form-group">
                <div class="custom-control custom-switch">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" class="custom-control-input" id="isActive" value="1" {{ old('is_active', $petShopPackage->is_active) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="isActive">Ativo</label>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ route('pet-shop-packages.index') }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Alterações</button>
        </div>
    </form>
</div>
@endsection
