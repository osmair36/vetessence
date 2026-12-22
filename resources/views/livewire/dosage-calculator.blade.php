<div>
    <div class="card card-outline card-success">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-calculator text-success mr-1"></i> Calculadora Posológica Veterinária</h5>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-4">
                    <label class="font-weight-bold">Espécie *</label>
                    <select wire:model.live="species" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach($speciesList as $s)
                            <option value="{{ $s }}">{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-5">
                    <label class="font-weight-bold">Fármaco (Bulário Veterinário) *</label>
                    <select wire:model.live="selectedDrugId" class="form-control" {{ !$species ? 'disabled' : '' }}>
                        <option value="">Selecione...</option>
                        @foreach($drugOptions as $d)
                            <option value="{{ $d->id }}">{{ $d->drug }} ({{ $d->dosage_mg_kg }} {{ $d->dose_unit ?: 'mg/kg' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label class="font-weight-bold">Peso do Paciente (kg) *</label>
                    <input type="number" wire:model.live="weightKg" class="form-control" step="0.05" min="0.05" placeholder="Ex.: 12.5">
                </div>
            </div>
            <button type="button" wire:click="calculate" class="btn btn-success btn-sm">
                <i class="fas fa-calculator mr-1"></i> Calcular Dose Veterinária
            </button>
            <small class="text-muted ml-2">Sem extrapolação de dose humana — utiliza apenas referências veterinárias cadastradas para a espécie.</small>

            @if($result)
                <div class="alert {{ !empty($result['max_dose_exceeded']) ? 'alert-warning' : 'alert-success' }} mt-3 mb-0">
                    <div class="d-flex justify-content-between align-items-start flex-wrap">
                        <div>
                            <strong>{{ $result['drug'] }}</strong> ({{ $result['species'] }}) · Peso: <strong>{{ $result['weight_kg'] }} kg</strong>
                            <div class="small">Referência: {{ $result['dosage_mg_kg'] }} {{ $result['dose_unit'] ?? 'mg/kg' }}
                                @if(!empty($result['min_calculated_dose_mg']) && !empty($result['max_calculated_dose_mg']))
                                    · Faixa calculada: <strong>{{ $result['min_calculated_dose_mg'] }} – {{ $result['max_calculated_dose_mg'] }} mg</strong>
                                @endif
                            </div>
                        </div>
                        <span class="badge {{ ($result['editorial_status'] ?? 'approved') === 'approved' ? 'badge-light' : 'badge-danger' }}">
                            {{ ($result['editorial_status'] ?? 'approved') === 'approved' ? 'Aprovado (RT/CRMV)' : 'Não Aprovado (' . ($result['editorial_status'] ?? '') . ')' }}
                        </span>
                    </div>
                    <h4 class="mt-2 mb-1">Dose calculada: <strong>{{ $result['calculated_dose_mg'] }} mg</strong></h4>
                    @if(!empty($result['max_dose_exceeded']))
                        <div class="small font-weight-bold text-danger">
                            <i class="fas fa-exclamation-triangle mr-1"></i> Dose bruta ({{ $result['raw_calculated_dose_mg'] }} mg) excedeu a dose máxima de {{ $result['max_dose'] }} mg — teto aplicado!
                        </div>
                    @elseif(!empty($result['max_dose']))
                        <div class="small">Dose máxima de referência: {{ $result['max_dose'] }} mg</div>
                    @endif
                    @if(!empty($result['route']) || !empty($result['frequency']) || !empty($result['default_duration']))
                        <div class="small mt-1">
                            @if(!empty($result['route'])) <strong>Via:</strong> {{ $result['route'] }} @endif
                            @if(!empty($result['frequency'])) · <strong>Frequência:</strong> {{ $result['frequency'] }} @endif
                            @if(!empty($result['default_duration'])) · <strong>Duração:</strong> {{ $result['default_duration'] }} @endif
                        </div>
                    @endif
                    @if(!empty($result['contraindications']))
                        <div class="small text-danger mt-1"><strong>Contraindicações:</strong> {{ $result['contraindications'] }}</div>
                    @endif
                    @if(!empty($result['species_warnings']))
                        <div class="small mt-1"><strong>Avisos de espécie:</strong> {{ $result['species_warnings'] }}</div>
                    @endif
                    @if(!empty($result['bibliographic_source']))
                        <div class="small text-muted mt-1"><strong>Fonte:</strong> {{ $result['bibliographic_source'] }}</div>
                    @endif
                </div>
            @endif

            @if($error)
                <div class="alert alert-danger mt-3 mb-0">{{ $error }}</div>
            @endif
        </div>
    </div>
</div>
