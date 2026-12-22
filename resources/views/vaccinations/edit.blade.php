@extends('layouts.adminlte', ['title' => 'Editar Registro Preventivo'])

@section('content')
@php
    $isScheduled = ($vaccination->status ?? 'applied') === 'scheduled';
    $resolvedType = old('record_type', $vaccination->record_type ?? 'vaccine');
    $resolvedReturnTo = old('return_to', $returnTo ?? request('return_to'));
    $cancelUrl = safe_return_to($resolvedReturnTo, route('vaccinations.index'), $vaccination->pet_id, 'card-vacinas');
    $selectedVaccine = old('vaccine', $vaccination->vaccine);
    $seenVacNames = [];
@endphp
<div class="row justify-content-center">
    <div class="col-md-9">
        <form action="{{ route('vaccinations.update', $vaccination) }}" method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-edit mr-1"></i> Editar {{ $vaccination->record_type_label }}
                        <span class="badge badge-{{ $vaccination->status_badge }} ml-2">{{ $vaccination->status_label }}</span>
                    </h3>
                    <div class="card-tools">
                        <a href="{{ $cancelUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
                    </div>
                </div>
                <div class="card-body">
                    @if($vaccination->pet)
                        <x-pet-context-field :pet="$vaccination->pet" :pets="$pets" :allowSwitch="false" />
                    @endif

                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_record_type">Classificação do Registro *</label>
                                <select name="record_type" id="vac_record_type" required class="form-control @error('record_type') is-invalid @enderror">
                                    <option value="vaccine" {{ $resolvedType === 'vaccine' ? 'selected' : '' }}>Vacina</option>
                                    <option value="dewormer" {{ $resolvedType === 'dewormer' ? 'selected' : '' }}>Vermífugo</option>
                                    <option value="antiparasitic" {{ $resolvedType === 'antiparasitic' ? 'selected' : '' }}>Antiparasitário</option>
                                    <option value="medication" {{ $resolvedType === 'medication' ? 'selected' : '' }}>Medicamento / Aplicação</option>
                                </select>
                                @error('record_type')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="vac_manual_status">Situação (Status)</label>
                                @php
                                    $selectedManualStatus = old('manual_status', $vaccination->effective_manual_status);
                                @endphp
                                <select name="manual_status" id="vac_manual_status" class="form-control @error('manual_status') is-invalid @enderror">
                                    @foreach(\App\Models\Vaccination::MANUAL_STATUS_OPTIONS as $stKey => $stLabel)
                                        <option value="{{ $stKey }}" {{ $selectedManualStatus === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                    @endforeach
                                </select>
                                @error('manual_status')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="vac_product_id">Produto Cadastrado (opcional)</label>
                                <select name="product_id" id="vac_product_id" class="form-control tom-select" data-max-options="150" data-placeholder="— Sem produto vinculado —">
                                    <option value="">— Sem produto vinculado —</option>
                                    @foreach($products as $p)
                                    <option value="{{ $p->id }}" data-name="{{ $p->name }}" data-active-ingredient="{{ $p->active_ingredient ?? '' }}" {{ (string) old('product_id', $vaccination->product_id) === (string) $p->id ? 'selected' : '' }}>
                                        {{ $p->name }} (estoque: {{ $p->stock }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-8">
                            <div class="form-group">
                                <label for="vac_vaccine">Nome da Vacina / Produto *</label>
                                <select name="vaccine" id="vac_vaccine" required class="form-control tom-select @error('vaccine') is-invalid @enderror" data-create="true" data-max-options="200">
                                    <option value="">Selecione ou digite...</option>
                                    @foreach(($vaccineOptions ?? []) as $opt)
                                        @php
                                            $vKey = mb_strtolower($opt['name']);
                                            if (isset($seenVacNames[$vKey])) continue;
                                            $seenVacNames[$vKey] = true;
                                        @endphp
                                        <option value="{{ $opt['name'] }}" {{ $selectedVaccine === $opt['name'] ? 'selected' : '' }}>
                                            {{ $opt['name'] }}{{ ($opt['source'] ?? '') === 'protocol' ? ' (Protocolo)' : '' }}
                                        </option>
                                    @endforeach
                                    @if($selectedVaccine !== '' && !isset($seenVacNames[mb_strtolower($selectedVaccine)]))
                                        <option value="{{ $selectedVaccine }}" selected>{{ $selectedVaccine }}</option>
                                    @endif
                                </select>
                                @error('vaccine')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_dose">Dosagem / Dose</label>
                                <input type="text" name="dose" id="vac_dose" value="{{ old('dose', $vaccination->dose) }}" class="form-control">
                            </div>
                        </div>
                    </div>

                    <div class="row js-parasite-only-fields" style="{{ in_array($resolvedType, ['dewormer', 'antiparasitic'], true) ? '' : 'display: none;' }}">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_active_ingredient">Princípio Ativo</label>
                                <input type="text" name="active_ingredient" id="vac_active_ingredient" class="form-control" value="{{ old('active_ingredient', $vaccination->active_ingredient) }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_parasite_subtype">Espectro / Subtipo</label>
                                <select name="parasite_subtype" id="vac_parasite_subtype" class="form-control">
                                    <option value="">— Opcional —</option>
                                    @foreach(\App\Models\Vaccination::PARASITE_SUBTYPES as $subKey => $subLabel)
                                        <option value="{{ $subKey }}" {{ old('parasite_subtype', $vaccination->parasite_subtype) === $subKey ? 'selected' : '' }}>{{ $subLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        @if($isScheduled)
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_scheduled_date">Data Prevista (Planejada) *</label>
                                <input type="date" name="scheduled_date" id="vac_scheduled_date" value="{{ old('scheduled_date', $vaccination->scheduled_date?->format('Y-m-d')) }}" required class="form-control @error('scheduled_date') is-invalid @enderror">
                                @error('scheduled_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        @else
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_date">Data de Aplicação *</label>
                                <input type="date" name="date" id="vac_date" value="{{ old('date', $vaccination->date?->format('Y-m-d')) }}" required class="form-control @error('date') is-invalid @enderror">
                                @error('date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        @endif
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_next_date">Próxima Aplicação / Dose</label>
                                <input type="date" name="next_date" id="vac_next_date" value="{{ old('next_date', $vaccination->next_date?->format('Y-m-d')) }}" class="form-control @error('next_date') is-invalid @enderror">
                                <input type="hidden" name="next_date_manual" id="vac_next_date_manual" value="1">
                                <small id="vac_schedule_feedback" class="form-text mt-1"></small>
                                @error('next_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_batch">Lote / Partida</label>
                                <input type="text" name="batch" id="vac_batch" value="{{ old('batch', $vaccination->batch ?? $vaccination->lot) }}" class="form-control">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_laboratory">Laboratório / Fabricante</label>
                                <input type="text" name="laboratory" id="vac_laboratory" list="laboratories-list" value="{{ old('laboratory', $vaccination->laboratory ?? $vaccination->manufacturer) }}" class="form-control">
                                <datalist id="laboratories-list">
                                    @foreach(($laboratories ?? []) as $lab)<option value="{{ $lab }}">@endforeach
                                </datalist>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_vet_id">Veterinário Responsável {{ $isScheduled ? '' : '*' }}</label>
                                <select name="vet_id" id="vac_vet_id" class="form-control @error('vet_id') is-invalid @enderror" {{ $isScheduled ? '' : 'required' }}>
                                    <option value="">Selecione...</option>
                                    @foreach($veterinarians as $vet)
                                    <option value="{{ $vet->id }}" {{ (string) old('vet_id', $vaccination->vet_id) === (string) $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                                    @endforeach
                                </select>
                                @error('vet_id')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="vac_notes">Observações</label>
                        <textarea name="notes" id="vac_notes" rows="2" class="wysiwyg form-control">{!! old('notes', $vaccination->notes) !!}</textarea>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <a href="{{ $cancelUrl }}" class="btn btn-secondary">
                            <i class="fas fa-arrow-left mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Voltar à Ficha' : 'Cancelar' }}
                        </a>
                        <button type="button" class="btn btn-outline-danger ml-2" onclick="if(confirm('Tem certeza que deseja excluir este registro de {{ addslashes($vaccination->vaccine) }}? Esta ação não pode ser desfeita.')) { document.getElementById('deleteVaccinationForm').submit(); }">
                            <i class="fas fa-trash mr-1"></i> Excluir
                        </button>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Salvar e voltar à ficha' : 'Salvar Alterações' }}
                    </button>
                </div>
            </div>
        </form>
        <form id="deleteVaccinationForm" action="{{ route('vaccinations.destroy', $vaccination) }}" method="POST" class="d-none">
            @csrf
            @method('DELETE')
            <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
        </form>
    </div>
</div>
@include('vaccinations._vaccine-autocomplete-script', [
    'vaccineOptions' => $vaccineOptions ?? [],
    'petSpeciesMap' => $pets->pluck('species', 'id'),
    'fixedPetSpecies' => $vaccination->pet?->species,
])
@if(!$isScheduled)
@include('partials.application-schedule-script', [
    'scheduleConfig' => [
        'context' => $resolvedType === 'vaccine' ? 'vaccination' : 'parasite_control',
        'fixedPetId' => $vaccination->pet_id,
        'excludeId' => $vaccination->id,
        'productSelector' => '#vac_product_id',
        'itemNameSelector' => '[name="vaccine"]',
        'activeIngredientSelector' => '#vac_active_ingredient',
        'doseSelector' => '#vac_dose',
        'applicationDateSelector' => '#vac_date',
        'nextDateSelector' => '#vac_next_date',
        'manualFlagSelector' => '#vac_next_date_manual',
        'feedbackSelector' => '#vac_schedule_feedback',
        'initiallyManual' => (bool) $vaccination->next_date,
    ],
])
@endif
@push('scripts')
<script>
(function() {
    const typeSelect = document.getElementById('vac_record_type');
    const parasiteRows = document.querySelectorAll('.js-parasite-only-fields');
    function syncType() {
        const val = typeSelect ? typeSelect.value : '';
        const isParasite = (val === 'dewormer' || val === 'antiparasitic');
        parasiteRows.forEach(el => { el.style.display = isParasite ? '' : 'none'; });
    }
    if (typeSelect) {
        typeSelect.addEventListener('change', syncType);
        syncType();
    }
})();
</script>
@endpush
@endsection
