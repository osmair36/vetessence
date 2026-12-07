@php
    $isCreate = ($mode ?? 'create') === 'create';
    $presets = $validityPresets ?? \App\Services\HealthCertificateValidityService::PRESET_DAYS;
    $defaultDays = $defaultValidityDays ?? \App\Services\HealthCertificateValidityService::DEFAULT_DAYS;

    $issueVal = old('issue_date', $issueDateValue ?? today()->toDateString());
    $expVal = old('expiration_date', $expirationDateValue ?? '');

    $initialManual = old('expiration_date_manual', $isCreate ? '0' : '1') == '1' ? '1' : '0';
    $initialPreset = old('validity_days', $initialManual === '0' ? (string) $defaultDays : '');

    $initialDiff = null;
    if ($issueVal && $expVal) {
        try {
            $initialDiff = (int) \Carbon\Carbon::parse($issueVal)->startOfDay()
                ->diffInDays(\Carbon\Carbon::parse($expVal)->startOfDay(), false);
        } catch (\Throwable $e) {
            $initialDiff = null;
        }
    }
@endphp

<div class="row">
    <div class="col-md-3">
        <div class="form-group">
            <label for="issue_date">Data Emissão *</label>
            <input type="date"
                   name="issue_date"
                   id="issue_date"
                   class="form-control @error('issue_date') is-invalid @enderror"
                   value="{{ $issueVal }}"
                   required>
            @error('issue_date')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="col-md-5">
        <div class="form-group">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <label for="expiration_date" class="mb-0">Validade</label>
                <span id="validity-mode-badge" class="badge {{ $initialManual === '0' ? 'badge-info' : 'badge-warning' }}" style="font-weight: 500;">
                    @if($initialManual === '0')
                        Automática (+{{ $initialPreset ?: $defaultDays }} dias)
                    @elseif($expVal !== '')
                        {{ $isCreate ? 'Alterada manualmente' : 'Salva' }}@if($initialDiff !== null) ({{ $initialDiff }} {{ $initialDiff === 1 ? 'dia' : 'dias' }})@endif
                    @else
                        Indeterminada
                    @endif
                </span>
            </div>

            <input type="hidden" name="expiration_date_manual" id="expiration_date_manual" value="{{ $initialManual }}">
            <input type="hidden" name="validity_days" id="validity_days" value="{{ $initialPreset }}">

            <input type="date"
                   name="expiration_date"
                   id="expiration_date"
                   class="form-control @error('expiration_date') is-invalid @enderror"
                   value="{{ $expVal }}"
                   min="{{ $issueVal }}">
            @error('expiration_date')<span class="invalid-feedback">{{ $message }}</span>@enderror

            <div class="mt-2 d-flex flex-wrap align-items-center" style="gap: 4px;" role="group" aria-label="Sugestões de validade">
                @foreach($presets as $days)
                    <button type="button"
                            class="btn btn-xs validity-preset-btn {{ ($initialManual === '0' && (int) $initialPreset === (int) $days) ? 'btn-primary' : 'btn-outline-primary' }}"
                            data-days="{{ $days }}">
                        {{ $days }} dias{{ $days === $defaultDays ? ' (Padrão)' : '' }}
                    </button>
                @endforeach
                <button type="button"
                        class="btn btn-xs btn-outline-secondary"
                        id="validity-clear-btn"
                        title="Deixar validade em branco (indeterminada)">
                    <i class="fas fa-times mr-1"></i>Limpar
                </button>
            </div>

            <div id="validity-recalc-prompt" class="mt-2 d-none">
                <small class="text-warning d-block">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    A data de emissão mudou, mas a validade manual foi preservada.
                    <button type="button" class="btn btn-link btn-xs p-0 ml-1 align-baseline font-weight-bold" id="validity-recalc-btn">
                        Recalcular (+<span id="validity-recalc-days">{{ $defaultDays }}</span> dias)
                    </button>
                </small>
            </div>

            <div id="validity-invalid-warning" class="mt-1 d-none">
                <small class="text-danger">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    A data de validade não pode ser anterior à data de emissão.
                </small>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="form-group">
            <label for="issuer_vet_id">Veterinário Emissor *</label>
            <x-tom-select name="issuer_vet_id" id="issuer_vet_id" :value="$selectedVetId" required>
                @foreach($veterinarians as $vet)
                    <option value="{{ $vet->id }}" {{ (string) $selectedVetId === (string) $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                @endforeach
            </x-tom-select>
        </div>
    </div>
</div>

<div class="alert alert-light border py-2 px-3 mb-3 d-flex justify-content-between align-items-center flex-wrap" id="validity-context-box" style="gap: 8px; font-size: 0.85rem;">
    <div>
        <i class="fas fa-info-circle text-info mr-1"></i>
        <span id="validity-context-text">
            Prazo padrão: <strong>10 dias</strong> (viagens nacionais aéreas e atestado clínico para CVI). Selecione <strong>30</strong> ou <strong>60 dias</strong> conforme a viagem, ou informe manualmente — sua alteração manual sempre prevalecerá.
        </span>
    </div>
    <button type="button" class="btn btn-xs btn-outline-info d-none" id="validity-mercosul-btn">
        <i class="fas fa-globe-americas mr-1"></i>Aplicar 60 dias (CVI Mercosul)
    </button>
</div>

@push('scripts')
<script>
(function () {
    const isCreateMode = @json($isCreate);
    const defaultDays = @json((int) $defaultDays);
    const presets = @json(array_values($presets));
    const mercosulKeywords = @json(\App\Services\HealthCertificateValidityService::MERCOSUL_KEYWORDS);

    const issueInput = document.getElementById('issue_date');
    const expInput = document.getElementById('expiration_date');
    const manualInput = document.getElementById('expiration_date_manual');
    const presetInput = document.getElementById('validity_days');
    const badge = document.getElementById('validity-mode-badge');
    const presetButtons = Array.from(document.querySelectorAll('.validity-preset-btn'));
    const clearBtn = document.getElementById('validity-clear-btn');
    const recalcPrompt = document.getElementById('validity-recalc-prompt');
    const recalcBtn = document.getElementById('validity-recalc-btn');
    const recalcDaysSpan = document.getElementById('validity-recalc-days');
    const invalidWarning = document.getElementById('validity-invalid-warning');
    const typeSelect = document.getElementById('type');
    const destinationInput = document.getElementById('destination');
    const contextText = document.getElementById('validity-context-text');
    const mercosulBtn = document.getElementById('validity-mercosul-btn');

    if (!issueInput || !expInput || !manualInput || !presetInput) {
        return;
    }

    let lastSuggestedDays = parseInt(presetInput.value, 10) || defaultDays;
    let initialIssueDate = issueInput.value;

    function parseYmd(str) {
        if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) {
            return null;
        }
        const parts = str.split('-').map(Number);
        return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    }

    function formatYmd(dateObj) {
        const y = dateObj.getUTCFullYear();
        const m = String(dateObj.getUTCMonth() + 1).padStart(2, '0');
        const d = String(dateObj.getUTCDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function addDaysYmd(ymd, days) {
        const base = parseYmd(ymd);
        if (!base) {
            return '';
        }
        const next = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth(), base.getUTCDate() + days));
        return formatYmd(next);
    }

    function diffDaysYmd(startYmd, endYmd) {
        const start = parseYmd(startYmd);
        const end = parseYmd(endYmd);
        if (!start || !end) {
            return null;
        }
        return Math.round((end.getTime() - start.getTime()) / 86400000);
    }

    function syncMinAttr() {
        if (issueInput.value) {
            expInput.setAttribute('min', issueInput.value);
        } else {
            expInput.removeAttribute('min');
        }
    }

    function updatePresetButtons() {
        const isManual = manualInput.value === '1';
        const activeDays = parseInt(presetInput.value, 10);

        presetButtons.forEach((btn) => {
            const btnDays = parseInt(btn.dataset.days, 10);
            const isActive = !isManual && activeDays === btnDays;
            btn.classList.toggle('btn-primary', isActive);
            btn.classList.toggle('btn-outline-primary', !isActive);
        });
    }

    function updateStatusUI() {
        const isManual = manualInput.value === '1';
        const diff = diffDaysYmd(issueInput.value, expInput.value);
        const hasNegativeDiff = diff !== null && diff < 0;

        if (invalidWarning) {
            invalidWarning.classList.toggle('d-none', !hasNegativeDiff);
        }
        expInput.classList.toggle('is-invalid', hasNegativeDiff);

        if (!badge) {
            return;
        }

        badge.classList.remove('badge-info', 'badge-warning', 'badge-secondary', 'badge-danger');

        if (hasNegativeDiff) {
            badge.classList.add('badge-danger');
            badge.textContent = 'Data anterior à emissão';
        } else if (!expInput.value) {
            badge.classList.add('badge-secondary');
            badge.textContent = isManual ? 'Manual — Indeterminada' : 'Indeterminada';
        } else if (!isManual) {
            const days = parseInt(presetInput.value, 10) || diff || defaultDays;
            badge.classList.add('badge-info');
            badge.textContent = `Automática (+${days} ${days === 1 ? 'dia' : 'dias'})`;
        } else {
            badge.classList.add('badge-warning');
            const label = isCreateMode ? 'Manual (prevalecerá)' : 'Manual / Salva';
            badge.textContent = diff !== null
                ? `${label} — ${diff} ${diff === 1 ? 'dia' : 'dias'}`
                : label;
        }

        updatePresetButtons();
    }

    function applyPreset(days) {
        if (!issueInput.value) {
            return;
        }
        const computed = addDaysYmd(issueInput.value, days);
        manualInput.value = '0';
        presetInput.value = String(days);
        lastSuggestedDays = days;
        expInput.value = computed;
        if (recalcPrompt) {
            recalcPrompt.classList.add('d-none');
        }
        updateStatusUI();
    }

    function updateContextHint() {
        if (!contextText) {
            return;
        }
        const type = typeSelect ? typeSelect.value : 'domestic';
        const destRaw = (destinationInput ? destinationInput.value : '').trim().toLowerCase();
        const isMercosul = destRaw !== '' && mercosulKeywords.some((kw) => destRaw.includes(kw));

        if (type === 'international') {
            contextText.innerHTML = '<strong>Viagem Internacional:</strong> o atestado clínico particular para emissão do CVI geralmente vale <strong>10 dias</strong>. Para o <strong>Mercosul</strong> (Argentina, Uruguai, Paraguai), o CVI do MAPA pode valer até <strong>60 dias</strong>. Confirme sempre as regras da transportadora e do país de destino.';
        } else if (type === 'boarding' || type === 'exhibition') {
            contextText.innerHTML = '<strong>Hospedagem / Eventos:</strong> a validade aceita normalmente varia entre <strong>10 e 30 dias</strong> conforme o regulamento do estabelecimento ou organizador.';
        } else if (type === 'domestic') {
            contextText.innerHTML = '<strong>Viagem Nacional:</strong> o prazo padrão oficial aceito pelas companhias aéreas é de <strong>10 dias</strong>. Algumas transportadoras rodoviárias aceitam até <strong>30 dias</strong>. Alterações manuais sempre prevalecem.';
        } else {
            contextText.innerHTML = 'Prazo padrão sugerido de <strong>10 dias</strong>. Selecione <strong>30</strong> ou <strong>60 dias</strong> ou informe manualmente — a data manual sempre prevalecerá.';
        }

        if (mercosulBtn) {
            mercosulBtn.classList.toggle('d-none', !isMercosul);
        }
    }

    // Cliques nos presets (10 / 30 / 60 dias)
    presetButtons.forEach((btn) => {
        btn.addEventListener('click', function () {
            const days = parseInt(this.dataset.days, 10);
            if (!isNaN(days)) {
                applyPreset(days);
            }
        });
    });

    // Botão Limpar (indeterminada manual)
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            manualInput.value = '1';
            presetInput.value = '';
            expInput.value = '';
            if (recalcPrompt) {
                recalcPrompt.classList.add('d-none');
            }
            updateStatusUI();
        });
    }

    // Botão de sugestão Mercosul (só aplica mediante clique do usuário)
    if (mercosulBtn) {
        mercosulBtn.addEventListener('click', function () {
            applyPreset(60);
        });
    }

    // Edição manual direta no campo Validade — prevalece sempre
    function handleManualEdit() {
        manualInput.value = '1';
        presetInput.value = '';
        const diff = diffDaysYmd(issueInput.value, expInput.value);
        if (diff !== null && presets.includes(diff)) {
            lastSuggestedDays = diff;
        }
        if (recalcPrompt) {
            recalcPrompt.classList.add('d-none');
        }
        updateStatusUI();
    }

    expInput.addEventListener('input', handleManualEdit);
    expInput.addEventListener('change', handleManualEdit);

    // Alteração na Data de Emissão
    function handleIssueDateChange() {
        syncMinAttr();
        if (!issueInput.value) {
            updateStatusUI();
            return;
        }

        if (manualInput.value === '0') {
            const activeDays = parseInt(presetInput.value, 10) || defaultDays;
            expInput.value = addDaysYmd(issueInput.value, activeDays);
            if (recalcPrompt) {
                recalcPrompt.classList.add('d-none');
            }
        } else if (expInput.value && issueInput.value !== initialIssueDate) {
            // Preserva a data manual/salva e oferece recálculo com 1 clique
            if (recalcDaysSpan) {
                recalcDaysSpan.textContent = String(lastSuggestedDays || defaultDays);
            }
            if (recalcPrompt) {
                recalcPrompt.classList.remove('d-none');
            }
        }

        updateStatusUI();
    }

    issueInput.addEventListener('input', handleIssueDateChange);
    issueInput.addEventListener('change', handleIssueDateChange);

    if (recalcBtn) {
        recalcBtn.addEventListener('click', function () {
            applyPreset(lastSuggestedDays || defaultDays);
        });
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', updateContextHint);
    }
    if (destinationInput) {
        destinationInput.addEventListener('input', updateContextHint);
        destinationInput.addEventListener('change', updateContextHint);
    }

    // Inicialização segura (em cadastro novo, se vier vazio e não manual, preenche +10d)
    const initialDiff = diffDaysYmd(issueInput.value, expInput.value);
    if (initialDiff !== null && presets.includes(initialDiff)) {
        lastSuggestedDays = initialDiff;
    }

    syncMinAttr();
    if (isCreateMode && manualInput.value === '0' && issueInput.value && !expInput.value) {
        applyPreset(parseInt(presetInput.value, 10) || defaultDays);
    } else {
        updateStatusUI();
    }
    updateContextHint();
})();
</script>
@endpush
