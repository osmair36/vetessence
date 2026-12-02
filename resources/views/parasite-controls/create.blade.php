@extends('layouts.adminlte', ['title' => 'Novo Controle Parasitário'])

@section('content')
@php
    $prePetId = old('pet_id', $selectedPetId ?? request('pet_id'));
    $defaultVetId = old('vet_id', auth()->user()?->is_veterinarian ? auth()->id() : '');
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('parasite-controls.index'), $prePetId ? (int) $prePetId : null, 'card-parasitario');
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-shield-virus mr-1"></i> Registrar / Programar Controle Parasitário</h3>
        <div class="card-tools">
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <form action="{{ route('parasite-controls.store') }}" method="POST">
        @csrf
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="pet_id">Pet *</label>
                        <x-tom-select name="pet_id" id="pet_id" :value="$prePetId" required>
                            @foreach($pets as $pet)
                                <option value="{{ $pet->id }}" {{ $prePetId == $pet->id ? 'selected' : '' }}>{{ $pet->name }} - {{ $pet->tutors->first()->name ?? 'Sem tutor' }}</option>
                            @endforeach
                        </x-tom-select>
                        @error('pet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_id">Produto Cadastrado (opcional)</label>
                        <select name="product_id" id="product_id" class="form-control @error('product_id') is-invalid @enderror">
                            <option value="">— Selecionar do cadastro —</option>
                            @foreach(($products ?? []) as $prod)
                                <option value="{{ $prod->id }}" data-name="{{ $prod->name }}" data-active-ingredient="{{ $prod->active_ingredient ?? '' }}" {{ old('product_id') == $prod->id ? 'selected' : '' }}>
                                    {{ $prod->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('product_id')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="product_name">Nome do Produto *</label>
                        <input type="text" name="product_name" id="product_name" class="form-control @error('product_name') is-invalid @enderror" value="{{ old('product_name') }}" placeholder="Ex: Drontal Plus, NexGard, Simparic" required>
                        @error('product_name')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="type">Tipo *</label>
                        <select name="type" id="type" class="form-control @error('type') is-invalid @enderror" required>
                            <option value="">Selecione</option>
                            <option value="flea" {{ old('type') == 'flea' ? 'selected' : '' }}>Pulga</option>
                            <option value="tick" {{ old('type') == 'tick' ? 'selected' : '' }}>Carrapato</option>
                            <option value="heartworm" {{ old('type') == 'heartworm' ? 'selected' : '' }}>Verme do Coração</option>
                            <option value="intestinal" {{ old('type') == 'intestinal' ? 'selected' : '' }}>Vermífugo</option>
                            <option value="combination" {{ old('type') == 'combination' ? 'selected' : '' }}>Combinado</option>
                        </select>
                        @error('type')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="active_ingredient">Princípio Ativo</label>
                        <input type="text" name="active_ingredient" id="active_ingredient" class="form-control" value="{{ old('active_ingredient') }}" placeholder="Ex: Praziquantel, Afoxolaner">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="dose">Dosagem</label>
                        <input type="text" name="dose" id="dose" class="form-control" value="{{ old('dose') }}" placeholder="Ex: 1 comprimido, 10-25 mg">
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="application_date" id="lbl_application_date">Data da Aplicação *</label>
                        <input type="date" name="application_date" id="application_date" class="form-control @error('application_date') is-invalid @enderror" value="{{ old('application_date', date('Y-m-d')) }}" required>
                        @error('application_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4" id="single_next_due_wrapper">
                    <div class="form-group">
                        <label for="next_due_date">Próxima Aplicação</label>
                        <input type="date" name="next_due_date" id="next_due_date" class="form-control @error('next_due_date') is-invalid @enderror" value="{{ old('next_due_date') }}">
                        <input type="hidden" name="next_due_date_manual" id="next_due_date_manual" value="{{ old('next_due_date') ? '1' : '0' }}">
                        <small id="pc_schedule_feedback" class="form-text mt-1"></small>
                        @error('next_due_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="batch">Lote</label>
                        <input type="text" name="batch" id="batch" class="form-control" value="{{ old('batch') }}">
                    </div>
                </div>
            </div>

            {{-- Programação de Série de Aplicações Futuras --}}
            <div class="card border-info mb-3">
                <div class="card-header bg-light py-2">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="schedule_future" name="schedule_future" value="1" {{ old('schedule_future') ? 'checked' : '' }}>
                        <label class="custom-control-label font-weight-bold text-info" for="schedule_future">
                            <i class="fas fa-calendar-plus mr-1"></i> Programar várias aplicações futuras (esquema recorrente personalizado)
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
                    <div id="series_preview_dates" class="alert alert-light border small mb-0 mt-1"></div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="vet_id">Veterinário <span id="vet_req_mark">*</span></label>
                        <x-tom-select name="vet_id" id="vet_id" :value="$defaultVetId">
                            @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}" {{ $defaultVetId == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                            @endforeach
                        </x-tom-select>
                        @error('vet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="notes">Observações</label>
                <textarea name="notes" id="notes" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                @error('notes')<span class="invalid-feedback">{{ $message }}</span>@enderror
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar</button>
        </div>
    </form>
</div>
@include('partials.application-schedule-script', [
    'scheduleConfig' => [
        'context' => 'parasite_control',
        'petSelector' => '#pet_id',
        'productSelector' => '#product_id',
        'itemNameSelector' => '#product_name',
        'activeIngredientSelector' => '#active_ingredient',
        'doseSelector' => '#dose',
        'applicationDateSelector' => '#application_date',
        'nextDateSelector' => '#next_due_date',
        'manualFlagSelector' => '#next_due_date_manual',
        'feedbackSelector' => '#pc_schedule_feedback',
        'initiallyManual' => (bool) old('next_due_date'),
    ],
])
@push('scripts')
<script>
(function() {
    const toggle = document.getElementById('schedule_future');
    const panel = document.getElementById('series_config_panel');
    const singleNext = document.getElementById('single_next_due_wrapper');
    const dateInput = document.getElementById('application_date');
    const intervalVal = document.getElementById('interval_value');
    const intervalUnit = document.getElementById('interval_unit');
    const countInput = document.getElementById('future_count');
    const firstApplied = document.getElementById('first_already_applied');
    const previewEl = document.getElementById('series_preview_dates');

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
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        return dd + '/' + mm + '/' + d.getFullYear();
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
        if (firstApplied.checked) {
            items.push('<span class="badge badge-success mr-1 mb-1">1ª (Realizada): ' + fmtBR(cursor) + '</span>');
            for (let i = 1; i <= qty; i++) {
                cursor = addIntervalJS(cursor, val, unit);
                items.push('<span class="badge badge-info mr-1 mb-1">' + (i + 1) + 'ª (Planejada): ' + fmtBR(cursor) + '</span>');
            }
        } else {
            for (let i = 0; i < qty; i++) {
                if (i > 0) cursor = addIntervalJS(cursor, val, unit);
                items.push('<span class="badge badge-info mr-1 mb-1">' + (i + 1) + 'ª (Planejada): ' + fmtBR(cursor) + '</span>');
            }
        }
        previewEl.innerHTML = '<strong><i class="far fa-calendar-check mr-1 text-info"></i> Datas previstas que serão agendadas:</strong><div class="mt-1">' + items.join(' ') + '</div>';
    }

    function syncVisibility() {
        const on = toggle && toggle.checked;
        panel.style.display = on ? 'block' : 'none';
        if (singleNext) singleNext.style.display = on ? 'none' : '';
        if (on) renderSeriesPreview();
    }

    if (toggle) {
        toggle.addEventListener('change', syncVisibility);
        [dateInput, intervalVal, intervalUnit, countInput, firstApplied].forEach(el => {
            if (el) el.addEventListener('change', renderSeriesPreview);
            if (el) el.addEventListener('input', renderSeriesPreview);
        });
        syncVisibility();
    }
})();
</script>
@endpush
@endsection
