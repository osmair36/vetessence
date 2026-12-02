@extends('layouts.adminlte', ['title' => 'Editar Solicitação de Exames'])

@section('content')
@php
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('laboratory-orders.index'), $order->pet_id);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Editar Solicitação - {{ $order->order_number }}</h3>
        <div class="card-tools">
            <a href="{{ route('laboratory-orders.print', $order) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir
            </a>
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('laboratory-orders.update', $order) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Nº da Solicitação</label>
                        <p class="form-control-plaintext font-weight-bold">{{ $order->order_number }}</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Animal</label>
                        <p class="form-control-plaintext"><strong>{{ $order->pet->name ?? '-' }}</strong> ({{ $order->pet?->tutors->first()?->name ?? 'Sem tutor' }})</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="vet_id">Veterinário Solicitante</label>
                        <select name="vet_id" id="vet_id" class="form-control">
                            @foreach(($veterinarians ?? []) as $vet)
                                <option value="{{ $vet->id }}" {{ old('vet_id', $order->vet_id) == $vet->id ? 'selected' : '' }}>
                                    {{ $vet->name }}@if($vet->crmv) — CRMV {{ $vet->crmv }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="order_date">Data da Solicitação</label>
                        <input type="date" name="order_date" id="order_date" class="form-control" value="{{ old('order_date', $order->order_date?->format('Y-m-d')) }}">
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="lab_name">Laboratório Externo / Destino (opcional)</label>
                        <input type="text" name="lab_name" id="lab_name" class="form-control" value="{{ old('lab_name', $order->lab_name) }}" placeholder="Ex: LabVet, TECSA">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control @error('status') is-invalid @enderror">
                            @foreach(['requested' => 'Solicitado', 'collected' => 'Coletado', 'in_analysis' => 'Em Análise', 'completed' => 'Concluído', 'cancelled' => 'Cancelado'] as $val => $label)
                                <option value="{{ $val }}" {{ old('status', $order->status) == $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="result_date">Data do Retorno / Resultado (opcional)</label>
                        <input type="date" name="result_date" id="result_date"
                               class="form-control @error('result_date') is-invalid @enderror"
                               value="{{ old('result_date', $order->result_date?->format('Y-m-d') ?? '') }}">
                        @error('result_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>

            <hr>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="mb-0">Exames Solicitados</h5>
                <button type="button" id="add-test-row" class="btn btn-success btn-sm">
                    <i class="fas fa-plus mr-1"></i> Adicionar Exame
                </button>
            </div>
            <div id="tests-container">
                @php
                    $existingTests = old('tests', $order->tests->map(fn($t) => ['test_name' => $t->test_name, 'observations' => $t->observations])->toArray());
                    if (empty($existingTests)) { $existingTests = [['test_name' => '', 'observations' => '']]; }
                @endphp
                @foreach($existingTests as $idx => $t)
                <div class="test-row border rounded p-2 mb-2 bg-light">
                    <div class="row align-items-end">
                        <div class="col-md-6">
                            <div class="form-group mb-1">
                                <label class="small mb-1">Nome do Exame *</label>
                                <input type="text" name="tests[{{ $idx }}][test_name]" value="{{ $t['test_name'] ?? '' }}" class="form-control form-control-sm" required>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-1">
                                <label class="small mb-1">Observação específica</label>
                                <input type="text" name="tests[{{ $idx }}][observations]" value="{{ $t['observations'] ?? '' }}" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="col-md-1 text-right mb-1">
                            <button type="button" class="btn btn-outline-danger btn-sm remove-test-btn" title="Remover"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>

            <div class="form-group mt-3">
                <label for="notes">Observações Clínicas</label>
                <textarea name="notes" id="notes" rows="3" class="wysiwyg form-control">{!! old('notes', $order->notes) !!}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save mr-1"></i> Salvar Alterações
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
(function() {
    function toggleResultDateRequired() {
        const status = document.getElementById('status').value;
        const resultDate = document.getElementById('result_date');
        if (status === 'completed') {
            resultDate.setAttribute('required', 'required');
        } else {
            resultDate.removeAttribute('required');
        }
    }
    document.getElementById('status').addEventListener('change', toggleResultDateRequired);
    toggleResultDateRequired();

    let idx = document.querySelectorAll('#tests-container .test-row').length;
    const container = document.getElementById('tests-container');
    document.getElementById('add-test-row').addEventListener('click', function() {
        const row = document.createElement('div');
        row.className = 'test-row border rounded p-2 mb-2 bg-light';
        row.innerHTML =
            '<div class="row align-items-end">' +
                '<div class="col-md-6"><div class="form-group mb-1"><label class="small mb-1">Nome do Exame *</label><input type="text" name="tests[' + idx + '][test_name]" class="form-control form-control-sm" required></div></div>' +
                '<div class="col-md-5"><div class="form-group mb-1"><label class="small mb-1">Observação específica</label><input type="text" name="tests[' + idx + '][observations]" class="form-control form-control-sm"></div></div>' +
                '<div class="col-md-1 text-right mb-1"><button type="button" class="btn btn-outline-danger btn-sm remove-test-btn"><i class="fas fa-times"></i></button></div>' +
            '</div>';
        container.appendChild(row);
        idx++;
    });
    container.addEventListener('click', function(e) {
        const rm = e.target.closest('.remove-test-btn');
        if (rm && container.querySelectorAll('.test-row').length > 1) {
            rm.closest('.test-row').remove();
        }
    });
})();
</script>
@endpush
@endsection
