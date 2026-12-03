@extends('layouts.adminlte', ['title' => 'Nova Solicitação de Exames'])

@section('content')
@php
    $prePetId = old('pet_id', $selectedPetId ?? request('pet_id'));
    $defaultVetId = old('vet_id', auth()->user()?->is_veterinarian ? auth()->id() : '');
    $resolvedReturnTo = old('return_to', $returnTo ?? request('return_to'));
    $backUrl = safe_return_to($resolvedReturnTo, route('laboratory-orders.index'), $prePetId ? (int) $prePetId : null, 'card-exames');
    $petsJson = $pets->mapWithKeys(function ($pet) {
        $tutor = $pet->tutors->first();
        return [$pet->id => [
            'name' => $pet->name,
            'species' => ucfirst((string) ($pet->species ?? '-')),
            'breed' => $pet->breed ?: 'SRD',
            'gender' => match(strtolower((string) ($pet->gender ?? ''))) { 'male', 'm', 'macho' => 'Macho', 'female', 'f', 'femea', 'fêmea' => 'Fêmea', default => 'Não informado' },
            'age' => $pet->age ?: 'Não informada',
            'weight' => $pet->weight ? number_format((float) $pet->weight, 2, ',', '.') . ' kg' : '-',
            'tutor_name' => $tutor?->name ?? 'Sem tutor vinculado',
            'tutor_phone' => $tutor?->phone ?? '-',
            'tutor_cpf' => $tutor?->cpf ?? '-',
        ]];
    });
    $examGroups = $commonExamGroups ?? ['Mais Solicitados' => ($commonExams ?? [])];
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-file-medical-alt mr-1"></i> Nova Solicitação de Exames Veterinários</h3>
        <div class="card-tools">
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('laboratory-orders.store') }}" method="POST">
        @csrf
        <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
        <input type="hidden" name="status" value="requested">
        <div class="card-body">
            <div class="alert alert-light border py-2 px-3 mb-3 small text-muted">
                <i class="fas fa-print text-primary mr-1"></i>
                Este formulário gera o <strong>Pedido Oficial de Exames Veterinários</strong> com cabeçalho da clínica, pronto para impressão e entrega em mãos ao tutor.
            </div>

            @if($errors->has('tests'))
                <div class="alert alert-danger py-2 px-3 mb-3">{{ $errors->first('tests') }}</div>
            @endif

            <div class="row">
                <div class="col-md-5">
                    <x-pet-context-field :pet="$selectedPet ?? null" :pets="$pets" :selectedId="$prePetId" label="Paciente (Animal) *" />
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="vet_id">Veterinário(a) Solicitante *</label>
                        <x-tom-select name="vet_id" id="vet_id" :value="$defaultVetId" required>
                            @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}" {{ (string) $defaultVetId === (string) $vet->id ? 'selected' : '' }}>
                                    {{ $vet->name }}@if($vet->crmv) — CRMV {{ $vet->crmv }}@endif
                                </option>
                            @endforeach
                        </x-tom-select>
                        @error('vet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="order_date">Data *</label>
                        <input type="date" name="order_date" id="order_date" class="form-control @error('order_date') is-invalid @enderror" value="{{ old('order_date', date('Y-m-d')) }}" required>
                        @error('order_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="urgency">Caráter *</label>
                        <select name="urgency" id="urgency" class="form-control @error('urgency') is-invalid @enderror">
                            <option value="routine" {{ old('urgency', 'routine') === 'routine' ? 'selected' : '' }}>Rotina / Eletivo</option>
                            <option value="urgent" {{ old('urgency') === 'urgent' ? 'selected' : '' }}>Urgente</option>
                        </select>
                        @error('urgency')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            {{-- Resumo automático dos dados do Pet e Tutor --}}
            <div id="pet-summary-box" class="alert alert-light border mb-3" style="display: none;">
                <div class="row small">
                    <div class="col-md-4">
                        <strong><i class="fas fa-paw mr-1 text-primary"></i> Paciente:</strong> <span id="sum-pet-name"></span><br>
                        <span class="text-muted">Espécie/Raça:</span> <span id="sum-pet-species"></span> / <span id="sum-pet-breed"></span>
                    </div>
                    <div class="col-md-4">
                        <span class="text-muted">Sexo / Idade:</span> <span id="sum-pet-gender"></span> | <span id="sum-pet-age"></span><br>
                        <span class="text-muted">Peso:</span> <span id="sum-pet-weight"></span>
                    </div>
                    <div class="col-md-4">
                        <strong><i class="fas fa-user mr-1 text-primary"></i> Tutor:</strong> <span id="sum-tutor-name"></span><br>
                        <span class="text-muted">Tel:</span> <span id="sum-tutor-phone"></span> | <span class="text-muted">CPF:</span> <span id="sum-tutor-cpf"></span>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="clinical_indication">Indicação Clínica / Suspeita Diagnóstica</label>
                        <input type="text" name="clinical_indication" id="clinical_indication"
                               class="form-control @error('clinical_indication') is-invalid @enderror"
                               value="{{ old('clinical_indication') }}"
                               placeholder="Ex: Avaliação pré-operatória, suspeita de hemoparasitose, êmese aguda...">
                        @error('clinical_indication')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="fasting_instructions">Preparo / Orientação de Jejum ao Tutor</label>
                        <input type="text" name="fasting_instructions" id="fasting_instructions"
                               class="form-control @error('fasting_instructions') is-invalid @enderror"
                               value="{{ old('fasting_instructions') }}"
                               placeholder="Ex: Jejum alimentar de 8 a 12 horas (água à vontade)">
                        <div class="mt-1 d-flex flex-wrap" style="gap: 4px;">
                            @foreach(($fastingPresets ?? []) as $preset)
                                <button type="button" class="btn btn-xs btn-outline-info fasting-preset-btn" data-preset="{{ $preset }}">
                                    {{ $preset }}
                                </button>
                            @endforeach
                        </div>
                        @error('fasting_instructions')<span class="invalid-feedback">{{ $message }}</span>@enderror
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

            {{-- Seleção rápida por grupo de exames --}}
            <div class="card card-outline card-light border mb-3">
                <div class="card-body py-2 px-3">
                    <small class="text-muted d-block mb-2"><strong>Atalhos rápidos:</strong> clique nos exames desejados para incluir na lista abaixo:</small>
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
                    $oldTests = old('tests', [['test_name' => '', 'observations' => '']]);
                    if (empty($oldTests)) { $oldTests = [['test_name' => '', 'observations' => '']]; }
                @endphp
                @foreach($oldTests as $idx => $t)
                <div class="test-row border rounded p-2 mb-2 bg-light">
                    <div class="row align-items-end">
                        <div class="col-md-6">
                            <div class="form-group mb-1">
                                <label class="small mb-1">Nome do Exame *</label>
                                <input type="text" name="tests[{{ $idx }}][test_name]" value="{{ $t['test_name'] ?? '' }}" class="form-control form-control-sm test-name-input" placeholder="Ex: Hemograma Completo, Ultrassonografia Abdominal..." required>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-1">
                                <label class="small mb-1">Material / Região / Observação específica (opcional)</label>
                                <input type="text" name="tests[{{ $idx }}][observations]" value="{{ $t['observations'] ?? '' }}" class="form-control form-control-sm" placeholder="Ex: Sangue EDTA, membro torácico direito, jejum 8h">
                            </div>
                        </div>
                        <div class="col-md-1 text-right mb-1">
                            <button type="button" class="btn btn-outline-danger btn-sm remove-test-btn" title="Remover exame">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>

            <div class="form-group mt-3 mb-0">
                <label for="notes">Observações Clínicas / Medicações em Uso (opcional)</label>
                <textarea name="notes" id="notes" rows="3" class="wysiwyg form-control @error('notes') is-invalid @enderror" placeholder="Informe medicações em uso, histórico clínico relevante ou cuidados especiais...">{{ old('notes') }}</textarea>
                @error('notes')<span class="invalid-feedback">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <div>
                <button type="submit" class="btn btn-outline-primary mr-1">
                    <i class="fas fa-save mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Salvar e voltar à ficha' : 'Salvar' }}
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
    const petsData = @json($petsJson);
    const getPetField = () => document.querySelector('[name="pet_id"]');
    const summaryBox = document.getElementById('pet-summary-box');

    function updatePetSummary() {
        const pf = getPetField();
        const id = pf ? pf.value : '';
        const info = petsData[id];
        if (!info) {
            summaryBox.style.display = 'none';
            return;
        }
        document.getElementById('sum-pet-name').textContent = info.name;
        document.getElementById('sum-pet-species').textContent = info.species;
        document.getElementById('sum-pet-breed').textContent = info.breed;
        document.getElementById('sum-pet-gender').textContent = info.gender;
        document.getElementById('sum-pet-age').textContent = info.age;
        document.getElementById('sum-pet-weight').textContent = info.weight;
        document.getElementById('sum-tutor-name').textContent = info.tutor_name;
        document.getElementById('sum-tutor-phone').textContent = info.tutor_phone;
        document.getElementById('sum-tutor-cpf').textContent = info.tutor_cpf;
        summaryBox.style.display = 'block';
    }

    document.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'pet_id') {
            updatePetSummary();
        }
    });
    setTimeout(updatePetSummary, 100);

    document.querySelectorAll('.fasting-preset-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const inp = document.getElementById('fasting_instructions');
            if (inp) inp.value = btn.dataset.preset || '';
        });
    });

    let testIndex = document.querySelectorAll('#tests-container .test-row').length;
    const container = document.getElementById('tests-container');

    function appendTestRow(nameValue) {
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
                '<div class="col-md-6"><div class="form-group mb-1">' +
                    '<label class="small mb-1">Nome do Exame *</label>' +
                    '<input type="text" name="tests[' + testIndex + '][test_name]" class="form-control form-control-sm test-name-input" placeholder="Ex: Hemograma Completo..." required>' +
                '</div></div>' +
                '<div class="col-md-5"><div class="form-group mb-1">' +
                    '<label class="small mb-1">Material / Região / Observação específica (opcional)</label>' +
                    '<input type="text" name="tests[' + testIndex + '][observations]" class="form-control form-control-sm" placeholder="Ex: Sangue EDTA, jejum 8h">' +
                '</div></div>' +
                '<div class="col-md-1 text-right mb-1">' +
                    '<button type="button" class="btn btn-outline-danger btn-sm remove-test-btn" title="Remover exame"><i class="fas fa-times"></i></button>' +
                '</div>' +
            '</div>';
        if (nameValue) {
            row.querySelector('.test-name-input').value = nameValue;
        }
        container.appendChild(row);
        testIndex++;
    }

    document.getElementById('add-test-row').addEventListener('click', function() {
        appendTestRow('');
    });

    document.querySelectorAll('.quick-exam-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            appendTestRow(btn.dataset.exam || '');
        });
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
