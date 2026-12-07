@extends('layouts.adminlte', ['title' => 'Registrar Vacina, Vermífugo, Antiparasitário ou Medicamento'])

@section('content')
@php
    $resolvedType = old('record_type', $defaultRecordType ?? '');
    $resolvedReturnTo = old('return_to', $returnTo ?? request('return_to'));
    $cancelUrl = safe_return_to($resolvedReturnTo, route('vaccinations.index'), $selectedPet->id ?? null, 'card-vacinas');
    $selectedVaccine = old('vaccine', $completingVaccination->vaccine ?? '');
    $seenVacNames = [];
@endphp
<div class="row justify-content-center">
    <div class="col-md-9">
        <form action="{{ route('vaccinations.store') }}" method="POST">
            @csrf
            <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
            <input type="hidden" name="submission_token" value="{{ $submissionToken ?? \Illuminate\Support\Str::uuid() }}">
            @if(!empty($completingVaccination))
                <input type="hidden" name="complete_vaccination_id" value="{{ $completingVaccination->id }}">
                <div class="alert alert-info">
                    <i class="fas fa-check-circle mr-1"></i>
                    Registrando aplicação para concluir a pendência de <strong>{{ $completingVaccination->vaccine }}</strong>
                    ({{ $completingVaccination->record_type_label }} — prevista para {{ $completingVaccination->next_date ? $completingVaccination->next_date->format('d/m/Y') : '-' }}).
                    Os lembretes futuros dessa pendência serão cancelados automaticamente ao salvar.
                </div>
            @endif
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-syringe mr-1"></i> Registrar / Programar Vacina, Vermífugo, Antiparasitário ou Medicamento</h3>
                    <div class="card-tools">
                        <a href="{{ $cancelUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
                    </div>
                </div>
                <div class="card-body">
                    <x-pet-context-field :pet="$selectedPet ?? null" :pets="$pets" :selectedId="$selectedPet->id ?? null" />

                    {{-- Classificação obrigatória --}}
                    <div class="row">
                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="vac_record_type">Classificação do Registro *</label>
                                <select name="record_type" id="vac_record_type" required class="form-control @error('record_type') is-invalid @enderror">
                                    <option value="">Selecione a classificação...</option>
                                    <option value="vaccine" {{ $resolvedType === 'vaccine' ? 'selected' : '' }}>Vacina</option>
                                    <option value="dewormer" {{ $resolvedType === 'dewormer' ? 'selected' : '' }}>Vermífugo</option>
                                    <option value="antiparasitic" {{ $resolvedType === 'antiparasitic' ? 'selected' : '' }}>Antiparasitário</option>
                                    <option value="medication" {{ $resolvedType === 'medication' ? 'selected' : '' }}>Medicamento / Aplicação</option>
                                </select>
                                @error('record_type')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="form-group">
                                <div class="d-flex justify-content-between align-items-center">
                                    <label for="vac_product_id" class="mb-1">Produto Cadastrado (opcional — protocolo e baixa de estoque)</label>
                                    <a href="{{ route('products.index') }}" target="_blank" class="small text-primary">
                                        <i class="fas fa-plus-circle"></i> Cadastrar novo produto
                                    </a>
                                </div>
                                <select name="product_id" id="vac_product_id" class="form-control tom-select" data-max-options="150" data-placeholder="— Sem produto vinculado —">
                                    <option value="">— Sem produto vinculado —</option>
                                    @foreach($products as $p)
                                    @php
                                        $catType = $p->product_type ?: ($p->category?->type ?? '');
                                        $trustedRecordType = in_array($catType, ['vaccine', 'dewormer', 'antiparasitic', 'medication'], true) ? $catType : '';
                                        $schedHint = $p->dose_schedule_summary;
                                    @endphp
                                    <option value="{{ $p->id }}"
                                            data-name="{{ $p->name }}"
                                            data-price="{{ (float) ($p->sale_price ?? 0) }}"
                                            data-active-ingredient="{{ $p->active_ingredient ?? '' }}"
                                            data-batch="{{ $p->batch_number ?? $p->lot_number ?? '' }}"
                                            data-trusted-type="{{ $trustedRecordType }}"
                                            {{ (string) old('product_id') === (string) $p->id ? 'selected' : '' }}>
                                        {{ $p->name }}@if($schedHint) [{{ $schedHint }}]@endif (estoque: {{ $p->stock ?? 0 }})@if($p->sale_price !== null) — R$ {{ number_format((float) $p->sale_price, 2, ',', '.') }}@endif
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-8">
                            <div class="form-group">
                                <label id="lbl_item_name" for="vac_vaccine">Nome da Vacina / Produto *</label>
                                <select name="vaccine" id="vac_vaccine" required class="form-control tom-select @error('vaccine') is-invalid @enderror" data-create="true" data-max-options="200" data-placeholder="Selecione ou digite o nome do item...">
                                    <option value="">Selecione ou digite o nome do item...</option>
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
                                <small id="vac_vaccine_hint" class="form-text text-muted">Clique para listar itens cadastrados ou digite livremente o nome da vacina, vermífugo ou antiparasitário.</small>
                                @error('vaccine')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_dose">Dosagem / Dose</label>
                                <input type="text" name="dose" id="vac_dose" value="{{ old('dose') }}" class="form-control @error('dose') is-invalid @enderror" placeholder="Ex: 1ª dose, 1 comp., Reforço">
                                @error('dose')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>

                    {{-- Campos específicos para Vermífugos e Antiparasitários --}}
                    <div class="row js-parasite-only-fields" style="{{ in_array($resolvedType, ['dewormer', 'antiparasitic'], true) ? '' : 'display: none;' }}">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_active_ingredient">Princípio Ativo</label>
                                <input type="text" name="active_ingredient" id="vac_active_ingredient" class="form-control @error('active_ingredient') is-invalid @enderror" value="{{ old('active_ingredient') }}" placeholder="Ex: Praziquantel, Sarolaner, Afoxolaner">
                                @error('active_ingredient')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_parasite_subtype">Espectro / Subtipo (opcional)</label>
                                <select name="parasite_subtype" id="vac_parasite_subtype" class="form-control @error('parasite_subtype') is-invalid @enderror">
                                    <option value="">— Opcional —</option>
                                    @foreach(\App\Models\Vaccination::PARASITE_SUBTYPES as $subKey => $subLabel)
                                        <option value="{{ $subKey }}" {{ old('parasite_subtype') === $subKey ? 'selected' : '' }}>{{ $subLabel }}</option>
                                    @endforeach
                                </select>
                                @error('parasite_subtype')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label id="lbl_application_date" for="vac_date">Data de Aplicação *</label>
                                <input type="date" name="date" id="vac_date" value="{{ old('date', date('Y-m-d')) }}" required class="form-control @error('date') is-invalid @enderror">
                                @error('date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-4" id="single_next_date_wrapper">
                            <div class="form-group">
                                <label for="vac_next_date">Próxima Aplicação / Dose</label>
                                <input type="date" name="next_date" id="vac_next_date" value="{{ old('next_date') }}" class="form-control @error('next_date') is-invalid @enderror">
                                <input type="hidden" name="next_date_manual" id="vac_next_date_manual" value="{{ old('next_date') ? '1' : '0' }}">
                                <small id="vac_schedule_feedback" class="form-text mt-1"></small>
                                @error('next_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="vac_batch">Lote / Partida</label>
                                <input type="text" name="batch" id="vac_batch" value="{{ old('batch') }}" class="form-control @error('batch') is-invalid @enderror" placeholder="Ex: 004/26">
                                @error('batch')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 js-vaccine-lab-field">
                            <div class="form-group">
                                <label for="vac_laboratory">Laboratório / Fabricante</label>
                                <input type="text" name="laboratory" id="vac_laboratory" list="laboratories-list" value="{{ old('laboratory', old('manufacturer', $completingVaccination->laboratory ?? '')) }}" class="form-control @error('laboratory') is-invalid @enderror" placeholder="Ex: ZOETIS, VIRBAC, PFIZER, MSD">
                                <datalist id="laboratories-list">
                                    @foreach(($laboratories ?? []) as $lab)
                                    <option value="{{ $lab }}">
                                    @endforeach
                                </datalist>
                                @error('laboratory')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="vac_vet_id">Veterinário Responsável <span id="vet_req_mark">*</span></label>
                                @php $defaultVetId = old('vet_id', auth()->user()?->is_veterinarian ? auth()->id() : ''); @endphp
                                <select name="vet_id" id="vac_vet_id" class="form-control @error('vet_id') is-invalid @enderror" required>
                                    <option value="">Selecione...</option>
                                    @foreach($veterinarians as $vet)
                                    <option value="{{ $vet->id }}" {{ (string) $defaultVetId === (string) $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                                    @endforeach
                                </select>
                                @error('vet_id')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>

                    {{-- Programação de Série de Aplicações Futuras --}}
                    <div class="card border-info mb-3">
                        <div class="card-header bg-light py-2">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="schedule_future" name="schedule_future" value="1" {{ old('schedule_future') ? 'checked' : '' }}>
                                <label class="custom-control-label font-weight-bold text-info" for="schedule_future">
                                    <i class="fas fa-calendar-plus mr-1"></i> Programar aplicações futuras em série (esquema recorrente)
                                </label>
                            </div>
                        </div>
                        <div class="card-body py-2" id="series_config_panel" style="{{ old('schedule_future') ? '' : 'display: none;' }}">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Intervalo entre aplicações *</label>
                                        <input type="number" name="interval_value" id="interval_value" min="1" max="730" class="form-control form-control-sm" value="{{ old('interval_value', 90) }}">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Unidade *</label>
                                        <select name="interval_unit" id="interval_unit" class="form-control form-control-sm">
                                            <option value="days" {{ old('interval_unit', 'days') === 'days' ? 'selected' : '' }}>Dias</option>
                                            <option value="weeks" {{ old('interval_unit') === 'weeks' ? 'selected' : '' }}>Semanas</option>
                                            <option value="months" {{ old('interval_unit') === 'months' ? 'selected' : '' }}>Meses</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Quantidade de aplicações futuras *</label>
                                        <input type="number" name="future_count" id="future_count" min="1" max="24" class="form-control form-control-sm" value="{{ old('future_count', 3) }}">
                                    </div>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <div class="form-group mb-2">
                                        <div class="custom-control custom-checkbox">
                                            <input type="hidden" name="first_already_applied" value="0">
                                            <input type="checkbox" class="custom-control-input" id="first_already_applied" name="first_already_applied" value="1" {{ old('first_already_applied', '1') == '1' ? 'checked' : '' }}>
                                            <label class="custom-control-label small" for="first_already_applied">1ª dose já aplicada na data inicial</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div id="series_auto_banner" class="alert alert-info py-2 px-3 small mb-2" style="display: none;"></div>
                            <div id="series_preview_dates" class="alert alert-light border small mb-0 mt-1"></div>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="vac_notes">Observações</label>
                        <textarea name="notes" id="vac_notes" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center flex-wrap">
                    <a href="{{ $cancelUrl }}" class="btn btn-secondary">
                        <i class="fas fa-arrow-left mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Voltar à Ficha' : 'Cancelar' }}
                    </a>
                    <div>
                        <button type="submit" name="save_and_new" value="1" class="btn btn-outline-primary mr-1">
                            <i class="fas fa-plus-circle mr-1"></i> Salvar e lançar outro
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save mr-1"></i> {{ $resolvedReturnTo === 'pet' ? 'Salvar e voltar à ficha' : 'Salvar' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
@include('vaccinations._vaccine-autocomplete-script', [
    'vaccineOptions' => $vaccineOptions ?? [],
    'petSpeciesMap' => $pets->pluck('species', 'id'),
    'fixedPetSpecies' => null,
])
@include('partials.application-schedule-script', [
    'scheduleConfig' => [
        'context' => 'vaccination',
        'petSelector' => '[name="pet_id"]',
        'productSelector' => '#vac_product_id',
        'itemNameSelector' => '[name="vaccine"]',
        'activeIngredientSelector' => '#vac_active_ingredient',
        'doseSelector' => '#vac_dose',
        'applicationDateSelector' => '#vac_date',
        'nextDateSelector' => '#vac_next_date',
        'manualFlagSelector' => '#vac_next_date_manual',
        'feedbackSelector' => '#vac_schedule_feedback',
        'initiallyManual' => (bool) old('next_date'),
    ],
])
@push('scripts')
<script>
(function() {
    const typeSelect = document.getElementById('vac_record_type');
    const productSelect = document.getElementById('vac_product_id');
    const parasiteRows = document.querySelectorAll('.js-parasite-only-fields');
    const subtypeSelect = document.getElementById('vac_parasite_subtype');
    const itemLabel = document.getElementById('lbl_item_name');
    const vetSelect = document.getElementById('vac_vet_id');
    const vetReqMark = document.getElementById('vet_req_mark');
    const dateLabel = document.getElementById('lbl_application_date');

    function syncRecordTypeUI() {
        const val = typeSelect ? typeSelect.value : '';
        const isParasite = (val === 'dewormer' || val === 'antiparasitic');
        parasiteRows.forEach(el => { el.style.display = isParasite ? '' : 'none'; });
        if (itemLabel) {
            if (val === 'vaccine') itemLabel.textContent = 'Vacina *';
            else if (val === 'dewormer') itemLabel.textContent = 'Vermífugo (Nome do Produto) *';
            else if (val === 'antiparasitic') itemLabel.textContent = 'Antiparasitário (Nome do Produto) *';
            else if (val === 'medication') itemLabel.textContent = 'Medicamento (Nome do Produto) *';
            else itemLabel.textContent = 'Nome da Vacina / Produto *';
        }
        if (val === 'dewormer' && subtypeSelect && !subtypeSelect.value) {
            subtypeSelect.value = 'intestinal';
        }
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', syncRecordTypeUI);
        syncRecordTypeUI();
    }

    if (productSelect) {
        productSelect.addEventListener('change', function() {
            const val = productSelect.tomselect ? productSelect.tomselect.getValue() : productSelect.value;
            const opt = val ? productSelect.querySelector('option[value="' + CSS.escape(String(val)) + '"]') : null;
            if (!opt || !opt.value) return;
            const trustedType = opt.dataset.trustedType || '';
            // Sugere classificação SOMENTE quando o produto tem categoria confiável no banco
            if (trustedType && typeSelect && !typeSelect.value) {
                typeSelect.value = trustedType;
                syncRecordTypeUI();
            }
            const prodName = (opt.dataset.name || '').trim();
            const vaccineEl = document.getElementById('vac_vaccine');
            if (prodName && vaccineEl) {
                const currentName = vaccineEl.tomselect ? String(vaccineEl.tomselect.getValue() || '').trim() : String(vaccineEl.value || '').trim();
                if (!currentName) {
                    if (vaccineEl.tomselect) {
                        if (!vaccineEl.tomselect.options[prodName]) {
                            vaccineEl.tomselect.addOption({ value: prodName, text: prodName, product_id: opt.value });
                        }
                        vaccineEl.tomselect.setValue(prodName, true);
                    } else {
                        vaccineEl.value = prodName;
                    }
                }
            }
            const activeIngInput = document.getElementById('vac_active_ingredient');
            if (activeIngInput && !activeIngInput.value && opt.dataset.activeIngredient) {
                activeIngInput.value = opt.dataset.activeIngredient;
            }
            const batchInput = document.getElementById('vac_batch');
            if (batchInput && !batchInput.value && opt.dataset.batch) {
                batchInput.value = opt.dataset.batch;
            }
        });
    }

    // Programação de série recorrente + projeção automática do produto
    const toggle = document.getElementById('schedule_future');
    const panel = document.getElementById('series_config_panel');
    const singleNext = document.getElementById('single_next_date_wrapper');
    const dateInput = document.getElementById('vac_date');
    const doseInput = document.getElementById('vac_dose');
    const intervalVal = document.getElementById('interval_value');
    const intervalUnit = document.getElementById('interval_unit');
    const countInput = document.getElementById('future_count');
    const firstApplied = document.getElementById('first_already_applied');
    const previewEl = document.getElementById('series_preview_dates');
    const autoBannerEl = document.getElementById('series_auto_banner');

    let userTouchedSeries = false;
    let seriesAutoEnabled = false;
    let lastAutoDoseLabel = null;
    let latestBoosterPreview = null;

    function addIntervalJS(baseDate, val, unit) {
        const d = new Date(baseDate.getTime());
        if (unit === 'weeks') {
            d.setDate(d.getDate() + val * 7);
        } else if (unit === 'months') {
            const origDay = d.getDate();
            d.setMonth(d.getMonth() + val);
            if (d.getDate() !== origDay) d.setDate(0);
        } else {
            d.setDate(d.getDate() + val);
        }
        return d;
    }

    function fmtBR(d) {
        return String(d.getDate()).padStart(2, '0') + '/' + String(d.getMonth() + 1).padStart(2, '0') + '/' + d.getFullYear();
    }

    function fmtISO(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function renderSeriesPreview() {
        if (!toggle || !toggle.checked) return;
        const baseStr = dateInput.value;
        const val = parseInt(intervalVal.value || '0', 10);
        const unit = intervalUnit.value || 'days';
        const qty = Math.min(24, Math.max(1, parseInt(countInput.value || '1', 10)));
        if (!baseStr || val < 1) {
            previewEl.innerHTML = '<span class="text-muted">Informe a data inicial e o intervalo para visualizar as datas programadas.</span>';
            return;
        }
        const parts = baseStr.split('-').map(Number);
        let cursor = new Date(parts[0], parts[1] - 1, parts[2]);
        const items = [];
        const total = firstApplied.checked ? (qty + 1) : qty;
        if (firstApplied.checked) {
            items.push(
                '<div class="d-inline-flex align-items-center bg-white border rounded px-2 py-1 mr-1 mb-1">' +
                '<span class="badge badge-success mr-1">1ª/' + total + ' Realizada</span>' +
                '<strong class="small">' + fmtBR(cursor) + '</strong>' +
                '</div>'
            );
            for (let i = 1; i <= qty; i++) {
                cursor = addIntervalJS(cursor, val, unit);
                const iso = fmtISO(cursor);
                items.push(
                    '<div class="d-inline-flex align-items-center bg-white border rounded px-2 py-1 mr-1 mb-1">' +
                    '<span class="badge badge-info mr-1">' + (i + 1) + 'ª/' + total + ' Planejada</span>' +
                    '<input type="date" name="planned_dates[]" value="' + iso + '" class="form-control form-control-sm border-0 p-0" style="width: 122px; height: auto; font-size: 0.82rem;">' +
                    '</div>'
                );
            }
        } else {
            for (let i = 0; i < qty; i++) {
                if (i > 0) cursor = addIntervalJS(cursor, val, unit);
                const iso = fmtISO(cursor);
                items.push(
                    '<div class="d-inline-flex align-items-center bg-white border rounded px-2 py-1 mr-1 mb-1">' +
                    '<span class="badge badge-info mr-1">' + (i + 1) + 'ª/' + total + ' Planejada</span>' +
                    '<input type="date" name="planned_dates[]" value="' + iso + '" class="form-control form-control-sm border-0 p-0" style="width: 122px; height: auto; font-size: 0.82rem;">' +
                    '</div>'
                );
            }
        }
        let html = '<strong><i class="far fa-calendar-check mr-1 text-info"></i> Prévia das datas que serão criadas (editáveis):</strong><div class="mt-2 d-flex flex-wrap">' + items.join('') + '</div>';
        if (latestBoosterPreview && latestBoosterPreview.label) {
            html += '<div class="mt-2 text-primary small"><i class="fas fa-redo-alt mr-1"></i>' + latestBoosterPreview.label + '</div>';
        }
        previewEl.innerHTML = html;
    }

    function syncSeriesVisibility() {
        const on = toggle && toggle.checked;
        if (panel) panel.style.display = on ? 'block' : 'none';
        if (singleNext) singleNext.style.display = on ? 'none' : '';
        if (dateLabel) dateLabel.textContent = on ? 'Data Inicial *' : 'Data de Aplicação *';
        const vetRequired = !on || (firstApplied && firstApplied.checked);
        if (vetSelect) vetSelect.required = vetRequired;
        if (vetReqMark) vetReqMark.style.display = vetRequired ? '' : 'none';
        if (on) renderSeriesPreview();
    }

    if (toggle) {
        toggle.addEventListener('change', function() {
            userTouchedSeries = true;
            if (!toggle.checked) seriesAutoEnabled = false;
            syncSeriesVisibility();
        });
        [dateInput, intervalVal, intervalUnit, countInput, firstApplied].forEach(el => {
            if (el) {
                el.addEventListener('change', syncSeriesVisibility);
                el.addEventListener('input', renderSeriesPreview);
            }
        });
        syncSeriesVisibility();
    }

    if (productSelect) {
        productSelect.addEventListener('change', function() {
            // Troca de produto libera projeção automática novamente
            userTouchedSeries = false;
        });
    }

    // Reage à projeção calculada pelo ApplicationScheduleController
    document.addEventListener('schedule:calculated', function(e) {
        const data = e.detail || {};
        const proj = data.projection || null;
        if (!proj) return;

        // Sugestão de classificação caso ainda vazia
        if (proj.suggested_record_type && typeSelect && !typeSelect.value) {
            typeSelect.value = proj.suggested_record_type;
            syncRecordTypeUI();
        }

        // Sugestão automática do rótulo da dose (ex.: "1ª dose (1/3)")
        if (doseInput && proj.suggested_dose_label) {
            const curDose = doseInput.value.trim();
            if (curDose === '' || curDose === lastAutoDoseLabel) {
                doseInput.value = proj.suggested_dose_label;
                lastAutoDoseLabel = proj.suggested_dose_label;
            }
        }

        latestBoosterPreview = proj.booster_preview || null;

        if (!userTouchedSeries && toggle) {
            if (proj.auto_schedule && proj.remaining_doses > 0 && proj.interval_value && proj.interval_unit) {
                intervalVal.value = proj.interval_value;
                intervalUnit.value = proj.interval_unit;
                countInput.value = proj.remaining_doses;
                toggle.checked = true;
                seriesAutoEnabled = true;
                if (autoBannerEl) {
                    autoBannerEl.innerHTML =
                        '<i class="fas fa-magic mr-1"></i><strong>Esquema automático detectado:</strong> ' +
                        (proj.total_doses ? (proj.total_doses + ' doses no total — ') : '') +
                        proj.remaining_doses + ' dose(s) restante(s) projetada(s) automaticamente abaixo. Você pode ajustar as datas ou desativar o agendamento em série se desejar.';
                    autoBannerEl.style.display = 'block';
                }
                syncSeriesVisibility();
            } else if (seriesAutoEnabled) {
                toggle.checked = false;
                seriesAutoEnabled = false;
                if (autoBannerEl) autoBannerEl.style.display = 'none';
                syncSeriesVisibility();
            } else if (autoBannerEl) {
                autoBannerEl.style.display = 'none';
            }
        }
    });
})();
</script>
@endpush
@endsection
