@extends('layouts.adminlte', ['title' => 'Editar Solicitação de Exames'])

@section('content')
@php
    $resolvedReturnTo = old('return_to', $returnTo ?? request('return_to'));
    $backUrl = safe_return_to($resolvedReturnTo, route('laboratory-orders.index'), $order->pet_id, 'card-exames');
    $examGroups = $commonExamGroups ?? ['Mais Solicitados' => ($commonExams ?? [])];
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Editar Solicitação de Exames — {{ $order->order_number }}</h3>
        <div class="card-tools">
            <a href="{{ route('laboratory-orders.print', $order) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir Pedido
            </a>
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('laboratory-orders.update', $order) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
        <input type="hidden" name="status" value="{{ old('status', $order->status ?? 'requested') }}">
        <div class="card-body">
            @if($errors->has('tests'))
                <div class="alert alert-danger py-2 px-3 mb-3">{{ $errors->first('tests') }}</div>
            @endif

            <div class="row">
                <div class="col-md-5">
                    @if($order->pet)
                        <x-pet-context-field :pet="$order->pet" :allowSwitch="false" label="Paciente (Animal)" />
                    @endif
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="vet_id">Veterinário(a) Solicitante *</label>
                        <select name="vet_id" id="vet_id" class="form-control">
                            @foreach(($veterinarians ?? []) as $vet)
                                <option value="{{ $vet->id }}" {{ (string) old('vet_id', $order->vet_id) === (string) $vet->id ? 'selected' : '' }}>
                                    {{ $vet->name }}@if($vet->crmv) — CRMV {{ $vet->crmv }}@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="order_date">Data *</label>
                        <input type="date" name="order_date" id="order_date" class="form-control" value="{{ old('order_date', $order->order_date?->format('Y-m-d')) }}">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="urgency">Caráter *</label>
                        <select name="urgency" id="urgency" class="form-control">
                            <option value="routine" {{ old('urgency', $order->urgency ?? 'routine') === 'routine' ? 'selected' : '' }}>Rotina / Eletivo</option>
                            <option value="urgent" {{ old('urgency', $order->urgency) === 'urgent' ? 'selected' : '' }}>Urgente</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="clinical_indication">Indicação Clínica / Suspeita Diagnóstica</label>
                        <input type="text" name="clinical_indication" id="clinical_indication" class="form-control"
                               value="{{ old('clinical_indication', $order->clinical_indication) }}"
                               placeholder="Ex: Avaliação pré-operatória, suspeita de hemoparasitose...">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="fasting_instructions">Preparo / Orientação de Jejum ao Tutor</label>
                        <input type="text" name="fasting_instructions" id="fasting_instructions" class="form-control"
                               value="{{ old('fasting_instructions', $order->fasting_instructions) }}"
                               placeholder="Ex: Jejum alimentar de 8 a 12 horas (água à vontade)">
                        <div class="mt-1 d-flex flex-wrap" style="gap: 4px;">
                            @foreach(($fastingPresets ?? []) as $preset)
                                <button type="button" class="btn btn-xs btn-outline-info fasting-preset-btn" data-preset="{{ $preset }}">
                                    {{ $preset }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <hr>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="mb-0"><i class="fas fa-vials mr-1"></i> Exames Solicitados *</h5>
                <button type="button" id="add-test-row" class="btn btn-success btn-sm">
                    <i class="fas fa-plus mr-1"></i> Adicionar Exame Livre
                </button>
            </div>

            <div class="card card-outline card-light border mb-3">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block mb-2"><strong>Atalhos rápidos:</strong> clique para incluir exames adicionais:</small>
                    @foreach($examGroups as $groupName => $examsList)
                        <div class="mb-2">
                            <span class="badge badge-light border text-dark mr-1 mb-1">{{ $groupName }}:</span>
                            @foreach($examsList as $examLabel)
                                <button type="button" class="btn btn-xs btn-outline-secondary quick-exam-btn mb-1 mr-1" data-exam="{{ $examLabel }}">
                                    + {{ $examLabel }}
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </div>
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
                                <input type="text" name="tests[{{ $idx }}][test_name]" value="{{ $t['test_name'] ?? '' }}" class="form-control form-control-sm test-name-input" required>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-1">
                                <label class="small mb-1">Material / Região / Observação específica</label>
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

            <div class="form-group mt-3 mb-0">
                <label for="notes">Observações Clínicas / Medicações em Uso</label>
                <textarea name="notes" id="notes" rows="3" class="wysiwyg form-control">{!! old('notes', $order->notes) !!}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <div>
                <button type="submit" class="btn btn-outline-primary mr-1">
                    <i class="fas fa-save mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Salvar e voltar à ficha' : 'Salvar Alterações' }}
                </button>
                <button type="submit" name="open_print" value="1" class="btn btn-primary">
                    <i class="fas fa-print mr-1"></i> Salvar e Imprimir Pedido
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function() {
    document.querySelectorAll('.fasting-preset-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const inp = document.getElementById('fasting_instructions');
            if (inp) inp.value = btn.dataset.preset || '';
        });
    });

    let idx = document.querySelectorAll('#tests-container .test-row').length;
    const container = document.getElementById('tests-container');

    function appendRow(nameValue) {
        if (nameValue) {
            const inputs = container.querySelectorAll('.test-name-input');
            for (const inp of inputs) {
                if (inp.value.trim() === '') {
                    inp.value = nameValue;
                    return;
                }
                if (inp.value.trim().toLowerCase() === nameValue.toLowerCase()) {
                    return;
                }
            }
        }
        const row = document.createElement('div');
        row.className = 'test-row border rounded p-2 mb-2 bg-light';
        row.innerHTML =
            '<div class="row align-items-end">' +
                '<div class="col-md-6"><div class="form-group mb-1"><label class="small mb-1">Nome do Exame *</label><input type="text" name="tests[' + idx + '][test_name]" class="form-control form-control-sm test-name-input" required></div></div>' +
                '<div class="col-md-5"><div class="form-group mb-1"><label class="small mb-1">Material / Região / Observação específica</label><input type="text" name="tests[' + idx + '][observations]" class="form-control form-control-sm"></div></div>' +
                '<div class="col-md-1 text-right mb-1"><button type="button" class="btn btn-outline-danger btn-sm remove-test-btn"><i class="fas fa-times"></i></button></div>' +
            '</div>';
        if (nameValue) {
            row.querySelector('.test-name-input').value = nameValue;
        }
        container.appendChild(row);
        idx++;
    }

    document.getElementById('add-test-row').addEventListener('click', function() { appendRow(''); });
    document.querySelectorAll('.quick-exam-btn').forEach(function(btn) {
        btn.addEventListener('click', function() { appendRow(btn.dataset.exam || ''); });
    });
    container.addEventListener('click', function(e) {
        const rm = e.target.closest('.remove-test-btn');
        if (!rm) return;
        const rows = container.querySelectorAll('.test-row');
        if (rows.length > 1) {
            rm.closest('.test-row').remove();
        } else {
            rows[0].querySelectorAll('input').forEach(i => i.value = '');
        }
    });
})();
</script>
@endpush
