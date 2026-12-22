@php
    $isEdit = isset($prescription) && $prescription;
    $prePetId = old('pet_id', $isEdit ? ($prescription->pet_id ?? $prescription->medicalRecord?->pet_id) : ($selectedPetId ?? request('pet_id')));
    $preMrId = old('medical_record_id', $isEdit ? $prescription->medical_record_id : ($selectedMedicalRecordId ?? request('medical_record_id')));
    $defaultVetId = old('vet_id', $isEdit ? ($prescription->vet_id ?? $prescription->medicalRecord?->vet_id ?? $prescription->created_by) : (auth()->user()?->is_veterinarian ? auth()->id() : ''));
    $rxType = old('prescription_type', $isEdit ? ($prescription->prescription_type ?? ($prescription->is_controlled ? 'controlled' : 'simple')) : 'simple');
    $rxDate = old('prescription_date', $isEdit ? ($prescription->prescription_date?->format('Y-m-d') ?? $prescription->created_at?->format('Y-m-d')) : date('Y-m-d'));

    $initialItems = old('items');
    if ($initialItems === null) {
        if ($isEdit && $prescription->relationLoaded('items') && $prescription->items->count() > 0) {
            $initialItems = $prescription->items->map(fn($it) => [
                'product_id' => $it->product_id,
                'drug_formulary_id' => $it->drug_formulary_id,
                'controlled_substance_id' => $it->controlled_substance_id,
                'medication_name' => $it->medication_name,
                'presentation' => $it->presentation,
                'concentration' => $it->concentration,
                'posology_mode' => $it->posology_mode ?: 'structured',
                'dosage' => $it->dosage,
                'unit' => $it->unit,
                'frequency' => $it->frequency,
                'duration' => $it->duration,
                'route' => $it->route,
                'quantity' => $it->quantity,
                'free_text_posology' => $it->free_text_posology,
                'instructions' => $it->instructions,
            ])->toArray();
        } elseif ($isEdit && !empty($prescription->medication)) {
            $initialItems = [[
                'medication_name' => $prescription->medication,
                'presentation' => '',
                'concentration' => '',
                'posology_mode' => 'structured',
                'dosage' => $prescription->dosage,
                'unit' => $prescription->unit,
                'frequency' => $prescription->frequency,
                'duration' => $prescription->duration,
                'route' => $prescription->route,
                'quantity' => '',
                'free_text_posology' => '',
                'instructions' => strip_tags((string) $prescription->instructions),
            ]];
        } else {
            $initialItems = [[
                'medication_name' => '',
                'presentation' => '',
                'concentration' => '',
                'posology_mode' => 'structured',
                'dosage' => '',
                'unit' => '',
                'frequency' => '',
                'duration' => '',
                'route' => 'Oral (VO)',
                'quantity' => '',
                'free_text_posology' => '',
                'instructions' => '',
            ]];
        }
    }

    $petsSummary = $pets->mapWithKeys(function ($p) {
        $t = $p->tutors->first();
        return [$p->id => [
            'name' => $p->name,
            'species' => $p->species_label,
            'breed' => $p->breed ?: 'SRD',
            'age' => $p->age ?: '-',
            'weight' => $p->weight ? number_format((float) $p->weight, 2, ',', '.') . ' kg' : '-',
            'tutor' => $t?->name ?? 'Sem tutor vinculado',
            'tutor_cpf' => $t?->cpf ?: ($t?->rg ?: '-'),
            'tutor_phone' => $t?->phone ?: '-',
        ]];
    });
@endphp

<input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">

{{-- Cabeçalho da Receita --}}
@php
    $contextPet = $isEdit ? $prescription->resolved_pet : ($selectedPet ?? null);
@endphp
<div class="row">
    <div class="col-md-5">
        <x-pet-context-field :pet="$contextPet" :pets="$pets" :selectedId="$prePetId" id="rx_pet_id" label="Animal *" />
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="rx_vet_id">Veterinário Responsável *</label>
            <x-tom-select name="vet_id" id="rx_vet_id" :value="$defaultVetId" required>
                @foreach($veterinarians as $vet)
                    <option value="{{ $vet->id }}" {{ $defaultVetId == $vet->id ? 'selected' : '' }}>
                        {{ $vet->name }}@if($vet->crmv) — CRMV {{ $vet->crmv }}@endif
                    </option>
                @endforeach
            </x-tom-select>
            @error('vet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-3">
        <div class="form-group">
            <label for="rx_date">Data da Prescrição *</label>
            <input type="date" name="prescription_date" id="rx_date" class="form-control" value="{{ $rxDate }}" required>
        </div>
    </div>
</div>

{{-- Resumo Automático do Animal / Tutor --}}
<div id="rx_pet_summary" class="alert alert-light border py-2 mb-3 small" style="display: none;">
    <div class="row">
        <div class="col-md-4"><strong>Animal:</strong> <span id="rxs_name"></span> (<span id="rxs_species"></span> / <span id="rxs_breed"></span>)</div>
        <div class="col-md-3"><strong>Idade / Peso:</strong> <span id="rxs_age"></span> | <span id="rxs_weight"></span></div>
        <div class="col-md-5"><strong>Tutor:</strong> <span id="rxs_tutor"></span> • <strong>CPF:</strong> <span id="rxs_cpf"></span> • <strong>Tel:</strong> <span id="rxs_phone"></span></div>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="form-group">
            <label for="rx_type">Tipo de Receita *</label>
            <select name="prescription_type" id="rx_type" class="form-control" required>
                <option value="simple" {{ $rxType === 'simple' ? 'selected' : '' }}>Receita Simples (1 via)</option>
                <option value="controlled" {{ $rxType === 'controlled' ? 'selected' : '' }}>Receita de Controle Especial (2 vias)</option>
            </select>
        </div>
    </div>
    <div class="col-md-3" id="rx_validity_wrap" style="{{ $rxType === 'controlled' ? '' : 'display:none;' }}">
        <div class="form-group">
            <label for="rx_validity_days">Validade (dias)</label>
            <input type="number" name="validity_days" id="rx_validity_days" min="1" max="365" class="form-control"
                   value="{{ old('validity_days', $isEdit ? ($prescription->validity_days ?? 30) : 30) }}">
        </div>
    </div>
    <div class="col-md-5">
        <div class="form-group">
            <label for="rx_medical_record_id">Prontuário Vinculado (opcional)</label>
            <select name="medical_record_id" id="rx_medical_record_id" class="form-control">
                <option value="">— Nenhum (receita avulsa do animal) —</option>
                @foreach($medicalRecords as $mr)
                    <option value="{{ $mr->id }}" {{ $preMrId == $mr->id ? 'selected' : '' }}>
                        #{{ $mr->id }} — {{ $mr->pet->name ?? 'Pet' }} ({{ $mr->date?->format('d/m/Y') }})
                    </option>
                @endforeach
            </select>
        </div>
    </div>
</div>

{{-- Aviso e Campos Opcionais da Receita de Controle Especial --}}
<div id="rx_controlled_panel" class="card border-warning mb-3" style="{{ $rxType === 'controlled' ? '' : 'display:none;' }}">
    <div class="card-header bg-warning py-2">
        <strong><i class="fas fa-exclamation-triangle mr-1"></i> Receita de Controle Especial — 2 Vias (Farmácia e Tutor)</strong>
    </div>
    <div class="card-body py-2">
        <p class="small text-muted mb-2">
            Serão geradas automaticamente a <strong>1ª Via (Retenção da Farmácia/Estabelecimento)</strong> e a <strong>2ª Via (Orientação ao Tutor)</strong> com quadros de Emitente (dados da clínica e CRMV), Animal/Proprietário, Comprador e Fornecedor. Os campos do comprador abaixo são opcionais (podem ficar em branco para preenchimento manual no ato da dispensação).
        </p>
        <div class="row">
            <div class="col-md-4"><div class="form-group mb-2"><label class="small mb-1">Nome do Comprador (opcional)</label><input type="text" name="buyer_name" class="form-control form-control-sm" value="{{ old('buyer_name', $isEdit ? $prescription->buyer_name : '') }}"></div></div>
            <div class="col-md-3"><div class="form-group mb-2"><label class="small mb-1">RG / CPF Comprador</label><input type="text" name="buyer_document" class="form-control form-control-sm" value="{{ old('buyer_document', $isEdit ? $prescription->buyer_document : '') }}"></div></div>
            <div class="col-md-3"><div class="form-group mb-2"><label class="small mb-1">Endereço Comprador</label><input type="text" name="buyer_address" class="form-control form-control-sm" value="{{ old('buyer_address', $isEdit ? $prescription->buyer_address : '') }}"></div></div>
            <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Telefone</label><input type="text" name="buyer_phone" class="form-control form-control-sm" value="{{ old('buyer_phone', $isEdit ? $prescription->buyer_phone : '') }}"></div></div>
        </div>
    </div>
</div>

<hr>

{{-- Seletor Rápido do Catálogo (sugere sem adicionar sem confirmação) --}}
<div class="card bg-light border mb-3">
    <div class="card-body py-2">
        <div class="row align-items-end">
            <div class="col-md-9">
                <label class="small font-weight-bold mb-1"><i class="fas fa-pills mr-1 text-primary"></i> Incluir medicamento do catálogo (Estoque / Bulário / Controlados) — opcional</label>
                <select id="rx_catalog_picker" class="form-control form-control-sm">
                    <option value="">Pesquise ou selecione um medicamento cadastrado para pré-preencher um novo item...</option>
                    @foreach($catalogItems as $cIdx => $cItem)
                        <option value="{{ $cIdx }}">{{ $cItem['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mt-2 mt-md-0">
                <button type="button" id="btn_add_from_catalog" class="btn btn-sm btn-outline-primary btn-block">
                    <i class="fas fa-plus mr-1"></i> Adicionar Selecionado
                </button>
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:.4rem;">
    <h5 class="mb-0"><i class="fas fa-prescription-bottle-alt mr-1"></i> Medicamentos Prescritos *</h5>
    <div class="d-flex flex-wrap" style="gap:.4rem;">
        @can('pharmacology.evaluate')
            <button type="button" id="btn_check_pharmacology" class="btn btn-outline-warning btn-sm font-weight-bold">
                <i class="fas fa-shield-alt mr-1"></i> Verificar Interações e Posologia
            </button>
        @endcan
        <button type="button" id="btn_add_blank_item" class="btn btn-success btn-sm">
            <i class="fas fa-plus mr-1"></i> Adicionar Medicamento Livre
        </button>
    </div>
</div>
<div id="rx_pharmacology_alerts" class="mb-3 d-none"></div>

<div id="rx_items_container">
    @foreach($initialItems as $idx => $item)
    @php $mode = $item['posology_mode'] ?? 'structured'; @endphp
    <div class="card border-secondary mb-3 rx-item-card" data-index="{{ $idx }}">
        <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
            <strong class="rx-item-title"><i class="fas fa-capsules text-primary mr-1"></i> Medicamento #<span class="rx-num">{{ $idx + 1 }}</span></strong>
            <div class="d-flex align-items-center">
                <div class="btn-group btn-group-toggle btn-group-sm mr-2" data-toggle="buttons">
                    <label class="btn btn-outline-secondary {{ $mode === 'structured' ? 'active' : '' }}">
                        <input type="radio" name="items[{{ $idx }}][posology_mode]" value="structured" class="rx-mode-radio" {{ $mode === 'structured' ? 'checked' : '' }}> Posologia Estruturada
                    </label>
                    <label class="btn btn-outline-secondary {{ $mode === 'free_text' ? 'active' : '' }}">
                        <input type="radio" name="items[{{ $idx }}][posology_mode]" value="free_text" class="rx-mode-radio" {{ $mode === 'free_text' ? 'checked' : '' }}> Texto Livre
                    </label>
                </div>
                <button type="button" class="btn btn-outline-danger btn-xs rx-remove-item" title="Remover medicamento">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
        <div class="card-body py-2">
            <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $item['product_id'] ?? '' }}" class="rx-product-id">
            <input type="hidden" name="items[{{ $idx }}][drug_formulary_id]" value="{{ $item['drug_formulary_id'] ?? '' }}" class="rx-formulary-id">
            <input type="hidden" name="items[{{ $idx }}][controlled_substance_id]" value="{{ $item['controlled_substance_id'] ?? '' }}" class="rx-controlled-id">

            <div class="row">
                <div class="col-md-5">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Medicamento / Produto *</label>
                        <input type="text" name="items[{{ $idx }}][medication_name]" value="{{ $item['medication_name'] ?? '' }}" class="form-control form-control-sm rx-med-name" placeholder="Ex: Amoxicilina + Clavulanato" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Apresentação</label>
                        <input type="text" name="items[{{ $idx }}][presentation]" value="{{ $item['presentation'] ?? '' }}" class="form-control form-control-sm" placeholder="Ex: Comprimido, Suspensão Oral">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Concentração</label>
                        <input type="text" name="items[{{ $idx }}][concentration]" value="{{ $item['concentration'] ?? '' }}" class="form-control form-control-sm" placeholder="Ex: 250 mg, 50 mg/mL">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Quantidade</label>
                        <input type="text" name="items[{{ $idx }}][quantity]" value="{{ $item['quantity'] ?? '' }}" class="form-control form-control-sm" placeholder="Ex: 1 caixa / 14 comp.">
                    </div>
                </div>
            </div>

            {{-- Posologia Estruturada --}}
            <div class="rx-structured-fields" style="{{ $mode === 'free_text' ? 'display:none;' : '' }}">
                <div class="row">
                    <div class="col-md-2">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Dosagem</label>
                            <input type="text" name="items[{{ $idx }}][dosage]" value="{{ $item['dosage'] ?? '' }}" class="form-control form-control-sm rx-dosage" placeholder="Ex: 1, 0,5, 2">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Unidade</label>
                            <input type="text" name="items[{{ $idx }}][unit]" list="rx_units_list" value="{{ $item['unit'] ?? '' }}" class="form-control form-control-sm rx-unit" placeholder="Ex: comprimido(s)">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Frequência (horas ou texto)</label>
                            <input type="text" name="items[{{ $idx }}][frequency]" list="rx_freq_list" value="{{ $item['frequency'] ?? '' }}" class="form-control form-control-sm rx-freq" placeholder="Ex: 24, 12, 8 ou a cada 12 horas">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Duração (dias ou texto)</label>
                            <input type="text" name="items[{{ $idx }}][duration]" list="rx_dur_list" value="{{ $item['duration'] ?? '' }}" class="form-control form-control-sm rx-dur" placeholder="Ex: 5, 7 ou 7 dias">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group mb-2">
                            <label class="small mb-1">Via de Administração</label>
                            <input type="text" name="items[{{ $idx }}][route]" list="rx_routes_list" value="{{ $item['route'] ?? '' }}" class="form-control form-control-sm rx-route" placeholder="Ex: Oral (VO)">
                        </div>
                    </div>
                </div>
                <div class="small text-info rx-posology-preview mb-2"></div>
            </div>

            {{-- Posologia Texto Livre --}}
            <div class="rx-freetext-fields" style="{{ $mode === 'free_text' ? '' : 'display:none;' }}">
                <div class="form-group mb-2">
                    <label class="small mb-1">Posologia em Texto Livre</label>
                    <textarea name="items[{{ $idx }}][free_text_posology]" rows="2" class="form-control form-control-sm" placeholder="Descreva livremente a forma de administração, horários, diluição ou esquema terapêutico...">{{ $item['free_text_posology'] ?? '' }}</textarea>
                </div>
            </div>

            <div class="form-group mb-1">
                <label class="small mb-1">Instruções complementares deste medicamento (opcional)</label>
                <input type="text" name="items[{{ $idx }}][instructions]" value="{{ $item['instructions'] ?? '' }}" class="form-control form-control-sm" placeholder="Ex: Administrar junto ao alimento; agitar antes de usar">
            </div>
        </div>
    </div>
    @endforeach
</div>

<datalist id="rx_units_list">
    @foreach($units as $u)<option value="{{ $u }}">@endforeach
</datalist>
<datalist id="rx_routes_list">
    @foreach($routes as $r)<option value="{{ $r }}">@endforeach
</datalist>
<datalist id="rx_freq_list">
    <option value="a cada 24 horas">
    <option value="a cada 12 horas">
    <option value="a cada 8 horas">
    <option value="a cada 6 horas">
    <option value="1x ao dia">
    <option value="2x ao dia">
    <option value="dose única">
</datalist>
<datalist id="rx_dur_list">
    <option value="3 dias">
    <option value="5 dias">
    <option value="7 dias">
    <option value="10 dias">
    <option value="14 dias">
    <option value="30 dias">
    <option value="uso contínuo">
</datalist>

<div class="form-group mt-3">
    <label for="general_instructions">Orientações Gerais do Tratamento (impressas no rodapé da receita)</label>
    <textarea name="general_instructions" id="general_instructions" data-editor-height="160" rows="3" class="wysiwyg form-control">{!! old('general_instructions', $isEdit ? ($prescription->general_instructions ?? $prescription->instructions) : '') !!}</textarea>
</div>

<div class="form-group mb-0">
    <label for="notes">Observações Internas (uso clínico — não obrigatoriamente impressas)</label>
    <textarea name="notes" id="notes" rows="2" class="form-control">{{ old('notes', $isEdit ? strip_tags((string) $prescription->notes) : '') }}</textarea>
</div>

@push('scripts')
<script>
(function() {
    const petsSummary = @json($petsSummary);
    const catalogItems = @json($catalogItems);
    const container = document.getElementById('rx_items_container');
    const getPetField = () => document.querySelector('[name="pet_id"]');
    const summaryEl = document.getElementById('rx_pet_summary');
    const rxTypeEl = document.getElementById('rx_type');
    const controlledPanel = document.getElementById('rx_controlled_panel');
    const validityWrap = document.getElementById('rx_validity_wrap');
    let nextIdx = container.querySelectorAll('.rx-item-card').length;

    function updatePetSummary() {
        const pf = getPetField();
        const info = pf ? petsSummary[pf.value] : null;
        if (!info) {
            summaryEl.style.display = 'none';
            return;
        }
        document.getElementById('rxs_name').textContent = info.name;
        document.getElementById('rxs_species').textContent = info.species;
        document.getElementById('rxs_breed').textContent = info.breed;
        document.getElementById('rxs_age').textContent = info.age;
        document.getElementById('rxs_weight').textContent = info.weight;
        document.getElementById('rxs_tutor').textContent = info.tutor;
        document.getElementById('rxs_cpf').textContent = info.tutor_cpf;
        document.getElementById('rxs_phone').textContent = info.tutor_phone;
        summaryEl.style.display = 'block';
    }

    function syncControlledUI() {
        const isCtrl = rxTypeEl && rxTypeEl.value === 'controlled';
        if (controlledPanel) controlledPanel.style.display = isCtrl ? 'block' : 'none';
        if (validityWrap) validityWrap.style.display = isCtrl ? 'block' : 'none';
    }

    function formatDoseJS(dosage, unit) {
        if (!dosage && !unit) return '';
        if (!unit) return dosage;
        const num = parseFloat(dosage.replace(',', '.'));
        let u = unit;
        const m = u.match(/^(.+)\(s\)$/i);
        if (m) {
            u = (!isNaN(num) && num <= 1) ? m[1] : (m[1] + 's');
        }
        return [dosage, u].filter(Boolean).join(' ');
    }

    function formatRouteJS(route) {
        if (!route) return '';
        const clean = route.replace(/\s*\([A-Z]{2,4}\)\s*$/, '').trim().toLowerCase() || route.toLowerCase();
        return clean.startsWith('via ') ? 'por ' + clean : 'por via ' + clean;
    }

    function formatFreqJS(freq) {
        if (!freq) return '';
        const mNum = freq.match(/^(\d+)\s*(?:h|hs|hr|hrs|hora|horas)?$/i);
        if (mNum && parseInt(mNum[1], 10) > 0) {
            const h = parseInt(mNum[1], 10);
            return 'a cada ' + h + (h === 1 ? ' hora' : ' horas');
        }
        const mPair = freq.match(/^(\d+)\s*\/\s*\1\s*(?:h|hs|hr|hrs|hora|horas)?$/i);
        if (mPair && parseInt(mPair[1], 10) > 0) {
            const h = parseInt(mPair[1], 10);
            return 'a cada ' + h + (h === 1 ? ' hora' : ' horas');
        }
        return freq;
    }

    function formatDurJS(dur) {
        if (!dur) return '';
        const mNum = dur.match(/^(\d+)$/);
        if (mNum && parseInt(mNum[1], 10) > 0) {
            const d = parseInt(mNum[1], 10);
            return 'durante ' + d + (d === 1 ? ' dia' : ' dias');
        }
        if (/^(?:durante|por)\s+/i.test(dur)) return dur;
        return 'durante ' + dur;
    }

    function updatePosologyPreview(card) {
        const preview = card.querySelector('.rx-posology-preview');
        if (!preview) return;
        const dosage = card.querySelector('.rx-dosage')?.value.trim() || '';
        const unit = card.querySelector('.rx-unit')?.value.trim() || '';
        const route = card.querySelector('.rx-route')?.value.trim() || '';
        const freq = card.querySelector('.rx-freq')?.value.trim() || '';
        const dur = card.querySelector('.rx-dur')?.value.trim() || '';
        const parts = [];
        const dosePart = formatDoseJS(dosage, unit);
        if (dosePart) parts.push('Administrar ' + dosePart);
        const routePart = formatRouteJS(route);
        if (routePart) parts.push(routePart);
        const freqPart = formatFreqJS(freq);
        if (freqPart) parts.push(freqPart);
        const durPart = formatDurJS(dur);
        if (durPart) parts.push(durPart);
        preview.innerHTML = parts.length
            ? '<i class="fas fa-magic mr-1"></i> <strong>Posologia na receita:</strong> ' + parts.join(' ') + '.'
            : '';
    }

    function renumberCards() {
        container.querySelectorAll('.rx-item-card').forEach((c, i) => {
            const num = c.querySelector('.rx-num');
            if (num) num.textContent = String(i + 1);
        });
    }

    function bindCardEvents(card) {
        card.querySelectorAll('.rx-mode-radio').forEach(radio => {
            radio.addEventListener('change', () => {
                const isFree = radio.value === 'free_text' && radio.checked;
                card.querySelector('.rx-structured-fields').style.display = isFree ? 'none' : '';
                card.querySelector('.rx-freetext-fields').style.display = isFree ? '' : 'none';
            });
        });
        card.querySelectorAll('.rx-dosage, .rx-unit, .rx-route, .rx-freq, .rx-dur').forEach(inp => {
            inp.addEventListener('input', () => updatePosologyPreview(card));
        });
        card.querySelector('.rx-remove-item')?.addEventListener('click', () => {
            if (container.querySelectorAll('.rx-item-card').length > 1) {
                card.remove();
                renumberCards();
            } else {
                card.querySelectorAll('input[type="text"], textarea').forEach(el => el.value = '');
                updatePosologyPreview(card);
            }
        });
        updatePosologyPreview(card);
    }

    function createItemCard(prefill = {}) {
        const idx = nextIdx++;
        const card = document.createElement('div');
        card.className = 'card border-secondary mb-3 rx-item-card';
        card.dataset.index = String(idx);
        card.innerHTML = `
            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
                <strong class="rx-item-title"><i class="fas fa-capsules text-primary mr-1"></i> Medicamento #<span class="rx-num"></span></strong>
                <div class="d-flex align-items-center">
                    <div class="btn-group btn-group-toggle btn-group-sm mr-2" data-toggle="buttons">
                        <label class="btn btn-outline-secondary active">
                            <input type="radio" name="items[${idx}][posology_mode]" value="structured" class="rx-mode-radio" checked> Posologia Estruturada
                        </label>
                        <label class="btn btn-outline-secondary">
                            <input type="radio" name="items[${idx}][posology_mode]" value="free_text" class="rx-mode-radio"> Texto Livre
                        </label>
                    </div>
                    <button type="button" class="btn btn-outline-danger btn-xs rx-remove-item" title="Remover"><i class="fas fa-trash"></i></button>
                </div>
            </div>
            <div class="card-body py-2">
                <input type="hidden" name="items[${idx}][product_id]" value="${prefill.product_id || ''}" class="rx-product-id">
                <input type="hidden" name="items[${idx}][drug_formulary_id]" value="${prefill.drug_formulary_id || ''}" class="rx-formulary-id">
                <input type="hidden" name="items[${idx}][controlled_substance_id]" value="${prefill.controlled_substance_id || ''}" class="rx-controlled-id">
                <div class="row">
                    <div class="col-md-5"><div class="form-group mb-2"><label class="small mb-1">Medicamento / Produto *</label><input type="text" name="items[${idx}][medication_name]" class="form-control form-control-sm rx-med-name" required></div></div>
                    <div class="col-md-3"><div class="form-group mb-2"><label class="small mb-1">Apresentação</label><input type="text" name="items[${idx}][presentation]" class="form-control form-control-sm" placeholder="Ex: Comprimido, Suspensão Oral"></div></div>
                    <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Concentração</label><input type="text" name="items[${idx}][concentration]" class="form-control form-control-sm" placeholder="Ex: 250 mg"></div></div>
                    <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Quantidade</label><input type="text" name="items[${idx}][quantity]" class="form-control form-control-sm" placeholder="Ex: 1 caixa"></div></div>
                </div>
                <div class="rx-structured-fields">
                    <div class="row">
                        <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Dosagem</label><input type="text" name="items[${idx}][dosage]" class="form-control form-control-sm rx-dosage" placeholder="Ex: 1"></div></div>
                        <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Unidade</label><input type="text" name="items[${idx}][unit]" list="rx_units_list" class="form-control form-control-sm rx-unit"></div></div>
                        <div class="col-md-3"><div class="form-group mb-2"><label class="small mb-1">Frequência (horas ou texto)</label><input type="text" name="items[${idx}][frequency]" list="rx_freq_list" class="form-control form-control-sm rx-freq" placeholder="Ex: 24, 12, 8 ou a cada 12 horas"></div></div>
                        <div class="col-md-2"><div class="form-group mb-2"><label class="small mb-1">Duração (dias ou texto)</label><input type="text" name="items[${idx}][duration]" list="rx_dur_list" class="form-control form-control-sm rx-dur" placeholder="Ex: 5, 7 ou 7 dias"></div></div>
                        <div class="col-md-3"><div class="form-group mb-2"><label class="small mb-1">Via de Administração</label><input type="text" name="items[${idx}][route]" list="rx_routes_list" class="form-control form-control-sm rx-route"></div></div>
                    </div>
                    <div class="small text-info rx-posology-preview mb-2"></div>
                </div>
                <div class="rx-freetext-fields" style="display:none;">
                    <div class="form-group mb-2"><label class="small mb-1">Posologia em Texto Livre</label><textarea name="items[${idx}][free_text_posology]" rows="2" class="form-control form-control-sm"></textarea></div>
                </div>
                <div class="form-group mb-1"><label class="small mb-1">Instruções complementares deste medicamento (opcional)</label><input type="text" name="items[${idx}][instructions]" class="form-control form-control-sm"></div>
            </div>
        `;
        card.querySelector('.rx-med-name').value = prefill.medication_name || '';
        card.querySelector('.rx-unit').value = prefill.unit || '';
        card.querySelector('.rx-route').value = prefill.route || 'Oral (VO)';
        container.appendChild(card);
        bindCardEvents(card);
        renumberCards();
    }

    container.querySelectorAll('.rx-item-card').forEach(bindCardEvents);

    document.getElementById('btn_add_blank_item')?.addEventListener('click', () => createItemCard());

    document.getElementById('btn_add_from_catalog')?.addEventListener('click', () => {
        const picker = document.getElementById('rx_catalog_picker');
        if (!picker || picker.value === '') return;
        const item = catalogItems[parseInt(picker.value, 10)];
        if (!item) return;

        // Se o primeiro card está totalmente vazio, preenche ele em vez de criar card vazio
        const firstCard = container.querySelector('.rx-item-card');
        const firstMed = firstCard?.querySelector('.rx-med-name');
        if (firstCard && firstMed && firstMed.value.trim() === '') {
            firstMed.value = item.name;
            if (item.unit) firstCard.querySelector('.rx-unit').value = item.unit;
            if (item.route) firstCard.querySelector('.rx-route').value = item.route;
            firstCard.querySelector('.rx-product-id').value = item.source === 'product' ? item.id : '';
            firstCard.querySelector('.rx-formulary-id').value = item.source === 'drug_formulary' ? item.id : '';
            firstCard.querySelector('.rx-controlled-id').value = item.source === 'controlled' ? item.id : '';
            updatePosologyPreview(firstCard);
        } else {
            createItemCard({
                medication_name: item.name,
                unit: item.unit || '',
                route: item.route || 'Oral (VO)',
                product_id: item.source === 'product' ? item.id : '',
                drug_formulary_id: item.source === 'drug_formulary' ? item.id : '',
                controlled_substance_id: item.source === 'controlled' ? item.id : '',
            });
        }
        if (item.is_controlled && rxTypeEl && rxTypeEl.value !== 'controlled') {
            rxTypeEl.value = 'controlled';
            syncControlledUI();
        }
        picker.value = '';
    });

    document.addEventListener('change', (e) => {
        if (e.target && e.target.name === 'pet_id') {
            updatePetSummary();
        }
    });
    setTimeout(updatePetSummary, 100);
    if (rxTypeEl) {
        rxTypeEl.addEventListener('change', syncControlledUI);
        syncControlledUI();
    }

    const checkPharmBtn = document.getElementById('btn_check_pharmacology');
    const pharmBox = document.getElementById('rx_pharmacology_alerts');
    if (checkPharmBtn && pharmBox) {
        checkPharmBtn.addEventListener('click', async () => {
            const items = [];
            container.querySelectorAll('.rx-item-card').forEach((card) => {
                const name = (card.querySelector('.rx-med-name')?.value || '').trim();
                const fid = card.querySelector('.rx-formulary-id')?.value || null;
                if (name) {
                    items.push({ name: name, drug_formulary_id: fid ? parseInt(fid, 10) : null });
                }
            });
            if (items.length === 0) {
                pharmBox.className = 'alert alert-info mb-3 small';
                pharmBox.textContent = 'Adicione ao menos um medicamento para verificar interações e referências posológicas.';
                return;
            }
            const species = (document.getElementById('rxs_species')?.textContent || '').trim();
            const rawWeight = (document.getElementById('rxs_weight')?.textContent || '').replace(',', '.').replace(/[^0-9.]/g, '');
            const weightKg = rawWeight ? parseFloat(rawWeight) : null;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            pharmBox.className = 'alert alert-light border mb-3 small';
            pharmBox.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Verificando interações medicamentosas e bulário veterinário...';

            try {
                const resp = await fetch(@json(route('pharmacology.evaluate')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ species: species || null, weight_kg: weightKg || null, items: items })
                });
                const data = await resp.json();
                let html = '';
                if (Array.isArray(data.interactions) && data.interactions.length > 0) {
                    html += '<div class="alert alert-danger py-2 mb-2"><strong><i class="fas fa-exclamation-triangle mr-1"></i> Interações Medicamentosas Detectadas (' + data.interactions.length + '):</strong><ul class="mb-0 mt-1">';
                    data.interactions.forEach((it) => {
                        html += '<li><strong>' + it.drug_a + ' + ' + it.drug_b + '</strong> [' + it.severity + ']: ' + (it.description || '') + (it.management ? ' <em>Conduta: ' + it.management + '</em>' : '') + '</li>';
                    });
                    html += '</ul></div>';
                }
                if (Array.isArray(data.alerts) && data.alerts.length > 0) {
                    data.alerts.forEach((al) => {
                        const cls = al.severity === 'danger' ? 'alert-danger' : (al.severity === 'warning' ? 'alert-warning' : 'alert-info');
                        html += '<div class="alert ' + cls + ' py-1 px-2 mb-1 small">' + al.message + '</div>';
                    });
                }
                if (!html) {
                    html = '<div class="alert alert-success py-2 mb-0 small"><i class="fas fa-check-circle mr-1"></i> Nenhuma interação medicamentosa cadastrada nem alerta crítico encontrado para os itens informados.</div>';
                }
                pharmBox.className = 'mb-3';
                pharmBox.innerHTML = html;
            } catch (err) {
                pharmBox.className = 'alert alert-danger mb-3 small';
                pharmBox.textContent = 'Erro ao consultar o serviço farmacológico.';
            }
        });
    }
})();
</script>
@endpush
