<div>
    <form wire:submit.prevent="save">
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Informações Básicas</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="mb-0">Pet *</label>
                                @if($petLocked && $lockedPetInfo && !$editMode)
                                    <button type="button" wire:click="unlockPet" class="btn btn-link btn-xs p-0 text-muted">
                                        <i class="fas fa-exchange-alt mr-1"></i>Trocar animal
                                    </button>
                                @endif
                            </div>
                            @if($petLocked && $lockedPetInfo)
                                <div class="border rounded px-2 py-2 d-flex align-items-center" style="background: #f0f7f2; border-color: #82b594 !important;">
                                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center mr-2 flex-shrink-0" style="width: 32px; height: 32px; background: #455e36; color: #fff;">
                                        <i class="fas fa-paw small"></i>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="font-weight-bold text-dark text-truncate" style="font-size: 0.9rem;">
                                            {{ $lockedPetInfo['name'] }}
                                            <span class="badge badge-success ml-1" style="font-size: 0.65rem; font-weight: 500;">Em foco</span>
                                        </div>
                                        <div class="small text-muted text-truncate">
                                            {{ $lockedPetInfo['species'] }} • {{ $lockedPetInfo['breed'] }}@if(!empty($lockedPetInfo['tutor'])) | {{ $lockedPetInfo['tutor'] }}@endif
                                        </div>
                                    </div>
                                </div>
                            @else
                                <x-tom-select wire="pet_id" :value="$pet_id" required>
                                    @foreach($pets as $pet)
                                    <option value="{{ $pet->id }}" {{ (string) $pet_id === (string) $pet->id ? 'selected' : '' }}>{{ $pet->name }} - {{ $pet->tutors->first()->name ?? '' }}</option>
                                    @endforeach
                                </x-tom-select>
                            @endif
                            @error('pet_id') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Veterinário *</label>
                            <x-tom-select wire="vet_id" :value="$vet_id" required>
                                @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}">{{ $vet->name }}</option>
                                @endforeach
                            </x-tom-select>
                            @error('vet_id') <span class="text-danger small">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Tipo *</label>
                            <select wire:model="type" required class="form-control">
                                <option value="">Selecione...</option>
                                <option value="consulta">Consulta</option>
                                <option value="cirurgia">Cirurgia</option>
                                <option value="emergencia">Emergência</option>
                                <option value="vacina">Vacina</option>
                                <option value="retorno">Retorno</option>
                                <option value="exame">Exame</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Data *</label>
                            <input type="date" wire:model="date" required class="form-control">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Hora *</label>
                            <input type="time" wire:model="time" required class="form-control">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-outline card-info mb-3">
            <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem;">
                <h5 class="card-title mb-0"><i class="fas fa-book-medical text-info mr-1"></i> Apoio Clínico — Modelos SOAP e Biblioteca Aprovada</h5>
                <a href="{{ route('clinical-library.index') }}" target="_blank" class="btn btn-xs btn-outline-info">Abrir Biblioteca Completa</a>
            </div>
            <div class="card-body py-2">
                <div class="row align-items-end">
                    <div class="col-md-5 mb-2">
                        <label class="small font-weight-bold mb-1">Aplicar Modelo SOAP Aprovado (preenche campos vazios)</label>
                        <div class="input-group input-group-sm">
                            <select wire:model="selectedTemplateId" class="form-control">
                                <option value="">Selecione um modelo SOAP...</option>
                                @foreach(($attendanceTemplates ?? []) as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ $tpl->specialty }})</option>
                                @endforeach
                            </select>
                            <div class="input-group-append">
                                <button type="button" wire:click="applyAttendanceTemplate" class="btn btn-info">Aplicar SOAP</button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-7 mb-2">
                        <label class="small font-weight-bold mb-1">Pesquisar na Biblioteca Clínica Aprovada</label>
                        <div class="input-group input-group-sm">
                            <input type="text" wire:model="libraryQuery" class="form-control" placeholder="Buscar patologia, sinais ou protocolo aprovado...">
                            <div class="input-group-append">
                                <button type="button" wire:click="searchClinicalLibrary" class="btn btn-outline-info"><i class="fas fa-search"></i> Buscar</button>
                            </div>
                        </div>
                    </div>
                </div>
                @if(!empty($libraryResults))
                    <div class="mt-2 border-top pt-2">
                        @foreach($libraryResults as $lib)
                            <div class="alert alert-light border py-1 px-2 mb-1 small">
                                <strong>{{ $lib['title'] }}</strong> ({{ $lib['species'] }} · {{ $lib['specialty'] }})
                                @if(!empty($lib['clinical_signs']))<div><strong>Sinais:</strong> {{ $lib['clinical_signs'] }}</div>@endif
                                @if(!empty($lib['suggested_exams']))<div><strong>Exames:</strong> {{ $lib['suggested_exams'] }}</div>@endif
                                @if(!empty($lib['treatment_guidelines']))<div><strong>Conduta:</strong> {{ $lib['treatment_guidelines'] }}</div>@endif
                                @if(!empty($lib['bibliographic_source']))<div class="text-muted">Fonte: {{ $lib['bibliographic_source'] }}</div>@endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Sinais Vitais</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Temperatura</label>
                            <input type="text" wire:model="vital_signs.temperature" placeholder="ºC" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Frequência Cardíaca</label>
                            <input type="text" wire:model="vital_signs.heart_rate" placeholder="bpm" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Frequência Respiratória</label>
                            <input type="text" wire:model="vital_signs.respiratory_rate" placeholder="mrm" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Peso</label>
                            <input type="text" wire:model="vital_signs.weight" placeholder="kg" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Mucosas</label>
                            <input type="text" wire:model="vital_signs.mucosa" placeholder="Normocoradas" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Hidratação</label>
                            <input type="text" wire:model="vital_signs.hydration" placeholder="Normal" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>Linfonodos</label>
                            <input type="text" wire:model="vital_signs.lymph_nodes" placeholder="Normais" class="form-control">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Anamnese e Exame Físico</h5>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label>Queixa Principal</label>
                    <textarea wire:model="chief_complaint" rows="2" class="wysiwyg form-control @error('chief_complaint') is-invalid @enderror"></textarea>
                    @error('chief_complaint') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label>Anamnese</label>
                    <textarea wire:model="anamnesis" rows="3" class="wysiwyg form-control @error('anamnesis') is-invalid @enderror"></textarea>
                    @error('anamnesis') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label>Exame Físico</label>
                    <textarea wire:model="physical_exam" rows="3" class="wysiwyg form-control @error('physical_exam') is-invalid @enderror"></textarea>
                    @error('physical_exam') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Diagnóstico e Tratamento</h5>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="mb-0">Diagnóstico</label>
                        <button type="button" class="btn btn-outline-info btn-sm" wire:click="suggestDiagnosis" wire:loading.attr="disabled" wire:target="suggestDiagnosis" title="Sugerir diagnóstico com IA">
                            <span wire:loading.remove wire:target="suggestDiagnosis"><i class="fas fa-robot"></i> Sugerir (IA)</span>
                            <span wire:loading wire:target="suggestDiagnosis"><i class="fas fa-spinner fa-spin"></i> Analisando...</span>
                        </button>
                    </div>
                    <textarea wire:model="diagnosis" rows="2" class="wysiwyg form-control @error('diagnosis') is-invalid @enderror" style="resize:vertical;"></textarea>
                    @error('diagnosis') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    @if($suggestionError)
                        <small class="text-danger">{{ $suggestionError }}</small>
                    @endif
                </div>
                <div class="form-group">
                    <label>Tratamento</label>
                    <textarea wire:model="treatment" rows="3" class="wysiwyg form-control @error('treatment') is-invalid @enderror"></textarea>
                    @error('treatment') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Prognóstico</label>
                            <select wire:model="prognosis" class="form-control">
                                <option value="">Selecione...</option>
                                <option value="bom">Bom</option>
                                <option value="reservado">Reservado</option>
                                <option value="grave">Grave</option>
                                <option value="obito">Óbito</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Observações</label>
                    <textarea wire:model="notes" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror"></textarea>
                    @error('notes') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="fas fa-biohazard text-danger mr-2"></i>Doenças Zoonóticas</h5>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">Registre doenças zoonóticas associadas a este atendimento.</p>
                @foreach($selectedDiseases as $index => $sd)
                <div class="row align-items-end mb-2 p-3 bg-light rounded">
                    <div class="col-md-8">
                        <div class="form-group mb-0">
                            <x-tom-select wire="selectedDiseases.{{ $index }}.disease_id" :value="$sd['disease_id'] ?? ''" placeholder="Selecione uma doença...">
                                @foreach($zoonoticDiseases as $disease)
                                <option value="{{ $disease->id }}">{{ $disease->name }}
                                    @if($disease->is_notifiable) 🔔 @endif
                                </option>
                                @endforeach
                            </x-tom-select>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-check">
                            <input type="checkbox" wire:model="selectedDiseases.{{ $index }}.is_suspected" class="form-check-input" id="disease-susp-{{ $index }}">
                            <label class="form-check-label small" for="disease-susp-{{ $index }}">Suspeito</label>
                        </div>
                    </div>
                    <div class="col-md-1 text-center">
                        <button type="button" wire:click="removeDisease({{ $index }})" class="btn btn-sm btn-outline-danger"><i class="fas fa-times"></i></button>
                    </div>
                </div>
                @endforeach
                <button type="button" wire:click="addDisease" class="btn btn-sm btn-outline-primary mt-2">
                    <i class="fas fa-plus mr-1"></i> Adicionar Doença Zoonótica
                </button>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Prescrições</h5>
            </div>
            <div class="card-body">
                @foreach($prescriptions as $index => $prescription)
                <div class="prescription-item row align-items-end mb-2 p-3 bg-light rounded">
                    <div class="col-md-3">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Medicamento *</label>
                            <input type="text" wire:model="prescriptions.{{ $index }}.medication" class="form-control form-control-sm" placeholder="Nome do medicamento">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Dosagem</label>
                            <input type="text" wire:model="prescriptions.{{ $index }}.dosage" class="form-control form-control-sm" placeholder="Ex: 50mg">
                        </div>
                    </div>
                    <div class="col-md-1">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Unidade</label>
                            <select wire:model="prescriptions.{{ $index }}.unit" class="form-control form-control-sm">
                                <option value="">...</option>
                                <option value="mg">mg</option>
                                <option value="g">g</option>
                                <option value="mL">mL</option>
                                <option value="cp">cp</option>
                                <option value="gotas">gotas</option>
                                <option value="UI">UI</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Frequência</label>
                            <input type="text" wire:model="prescriptions.{{ $index }}.frequency" class="form-control form-control-sm" placeholder="Ex: 8h">
                        </div>
                    </div>
                    <div class="col-md-1">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Duração</label>
                            <input type="text" wire:model="prescriptions.{{ $index }}.duration" class="form-control form-control-sm" placeholder="Ex: 7 dias">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label class="small text-muted">Via</label>
                            <select wire:model="prescriptions.{{ $index }}.route" class="form-control form-control-sm">
                                <option value="oral">Oral</option>
                                <option value="topic">Tópico</option>
                                <option value="sc">SC</option>
                                <option value="im">IM</option>
                                <option value="iv">IV</option>
                                <option value="otologic">Otológico</option>
                                <option value="oftalmic">Oftálmico</option>
                                <option value="rectal">Retal</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-1 text-center">
                        <button type="button" wire:click="removePrescription({{ $index }})" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
                @endforeach
                <button type="button" wire:click="addPrescription" class="btn btn-sm btn-outline-primary mt-2">
                    <i class="fas fa-plus mr-1"></i> Adicionar Prescrição
                </button>
                @error('prescriptions.*.medication') <span class="text-danger small d-block mt-1">{{ $message }}</span> @enderror
            </div>
        </div>

        @php
            $cancelUrl = safe_return_to($returnTo, route('medical-records.index'), $pet_id ? (int) $pet_id : null, 'card-atendimentos');
        @endphp
        <div class="text-right">
            <a href="{{ $cancelUrl }}" class="btn btn-secondary">{{ $returnTo === 'pet' ? 'Voltar à Ficha' : 'Cancelar' }}</a>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                <i class="fas fa-save mr-1"></i> {{ $returnTo === 'pet' ? 'Salvar e voltar à ficha' : 'Salvar' }}
            </button>
        </div>
    </form>
</div>
