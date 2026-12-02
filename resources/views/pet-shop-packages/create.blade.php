@extends('layouts.adminlte', ['title' => 'Novo Pacote'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-gift mr-1"></i> Novo Pacote Banho & Tosa / Petshop</h3>
        <div class="card-tools">
            <a href="{{ route('pet-shop-packages.index') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <form action="{{ route('pet-shop-packages.store') }}" method="POST">
        @csrf
        <div class="card-body">
            <div class="row">
                <div class="col-md-5">
                    <div class="form-group">
                        <label>Nome do Pacote *</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Ex: Pacote Mensal 4 Banhos" required>
                        @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label>Tipo *</label>
                        <select name="type" class="form-control @error('type') is-invalid @enderror" required>
                            <option value="grooming" {{ old('type', 'grooming') == 'grooming' ? 'selected' : '' }}>Banho & Tosa</option>
                            @if(feature_enabled('boardings'))
                                <option value="boarding" {{ old('type') == 'boarding' ? 'selected' : '' }}>Hotel</option>
                                <option value="both" {{ old('type') == 'both' ? 'selected' : '' }}>Ambos</option>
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
                            <option value="weekly" {{ old('default_frequency') == 'weekly' ? 'selected' : '' }}>Semanal</option>
                            <option value="biweekly" {{ old('default_frequency') == 'biweekly' ? 'selected' : '' }}>Quinzenal</option>
                            <option value="monthly" {{ old('default_frequency') == 'monthly' ? 'selected' : '' }}>Mensal</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Unidade *</label>
                        <select name="branch_id" class="form-control @error('branch_id') is-invalid @enderror" required>
                            <option value="">Selecione</option>
                            @foreach(\App\Models\Branch::where('is_active', true)->get() as $b)
                                <option value="{{ $b->id }}" {{ old('branch_id', auth()->user()?->branch_id) == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                            @endforeach
                        </select>
                        @error('branch_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Preço do Pacote (R$) *</label>
                        <input type="number" step="0.01" min="0" name="total_price" class="form-control" value="{{ old('total_price') }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Preço Avulso Original (R$) *</label>
                        <input type="number" step="0.01" min="0" name="original_price" class="form-control" value="{{ old('original_price') }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Validade (dias) *</label>
                        <input type="number" min="1" name="validity_days" class="form-control" value="{{ old('validity_days', 30) }}" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Qtd. de Sessões *</label>
                        <input type="number" min="1" name="max_uses" class="form-control" value="{{ old('max_uses', 4) }}" required>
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
                                       {{ in_array($svc->id, old('service_ids', [])) ? 'checked' : '' }}>
                                <label class="custom-control-label small" for="pkg_svc_{{ $svc->id }}">
                                    {{ $svc->name }} <span class="text-muted">(R$ {{ number_format($svc->price, 2, ',', '.') }})</span>
                                </label>
                            </div>
                        </div>
                        @empty
                        <div class="col-12 small text-muted">Nenhum serviço ativo cadastrado em Configurações → Serviços.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Descrição / Observações</label>
                <textarea name="description" rows="2" class="form-control">{{ old('description') }}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ route('pet-shop-packages.index') }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Pacote</button>
        </div>
    </form>
</div>
@endsection
