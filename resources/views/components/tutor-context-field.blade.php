@props([
    'tutor' => null,
    'tutors' => [],
    'name' => 'tutor_id',
    'id' => 'tutor_id',
    'label' => 'Tutor *',
    'required' => true,
    'allowSwitch' => true,
])
@php
    $resolvedTutor = $tutor;
    $resolvedId = old($name, $resolvedTutor?->id ?? '');
    $isLockedContext = (bool) ($tutor !== null && (string) $resolvedId === (string) $tutor->id);
    $uid = $id . '_tctx_' . substr(md5($id . $name), 0, 6);
@endphp

<div class="form-group tutor-context-field" id="{{ $uid }}_root">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <label for="{{ $id }}" class="mb-0">{{ $label }}</label>
        @if($isLockedContext && $allowSwitch)
            <button type="button" class="btn btn-link btn-xs p-0 text-muted js-unlock-tutor-ctx" data-target="{{ $uid }}">
                <i class="fas fa-exchange-alt mr-1"></i>Trocar tutor
            </button>
        @endif
    </div>

    @if($isLockedContext)
        <div id="{{ $uid }}_locked_card" class="border rounded px-3 py-2 d-flex align-items-center justify-content-between" style="background: #f0f7f2; border-color: #82b594 !important;">
            <div class="d-flex align-items-center">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center mr-2" style="width: 34px; height: 34px; background: #455e36; color: #fff;">
                    <i class="fas fa-user"></i>
                </div>
                <div>
                    <div class="font-weight-bold text-dark">
                        {{ $resolvedTutor->name }}
                        <span class="badge badge-success ml-1" style="font-size: 0.7rem; font-weight: 500;">Cadastro em foco</span>
                    </div>
                    <div class="small text-muted">
                        @if($resolvedTutor->cpf) CPF: {{ $resolvedTutor->cpf }} @endif
                        @if($resolvedTutor->phone) • Tel: {{ $resolvedTutor->phone }} @endif
                    </div>
                </div>
            </div>
            <input type="hidden" name="{{ $name }}" id="{{ $id }}" value="{{ $resolvedTutor->id }}" data-locked-tutor="1">
        </div>
    @endif

    @if(!$isLockedContext || $allowSwitch)
        <div id="{{ $uid }}_select_wrap" style="{{ $isLockedContext ? 'display: none;' : '' }}">
            <x-tom-select
                :name="$isLockedContext ? '' : $name"
                :id="$isLockedContext ? ($id . '_picker') : $id"
                :value="$resolvedId"
                :required="!$isLockedContext && $required"
                data-original-name="{{ $name }}"
                data-original-id="{{ $id }}"
            >
                @foreach($tutors as $t)
                    <option value="{{ $t->id }}" {{ (string) $resolvedId === (string) $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                @endforeach
            </x-tom-select>
        </div>
    @endif
    @error($name)<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
</div>

@if($isLockedContext && $allowSwitch)
@once
@push('scripts')
<script>
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-unlock-tutor-ctx');
    if (!btn) return;
    const uid = btn.dataset.target;
    const card = document.getElementById(uid + '_locked_card');
    const wrap = document.getElementById(uid + '_select_wrap');
    if (!card || !wrap) return;
    const hidden = card.querySelector('input[type="hidden"]');
    const sel = wrap.querySelector('select');
    if (hidden && sel) {
        sel.name = sel.dataset.originalName || hidden.name;
        sel.id = sel.dataset.originalId || hidden.id;
        sel.required = true;
        hidden.disabled = true;
        hidden.removeAttribute('name');
    }
    card.style.display = 'none';
    wrap.style.display = 'block';
    btn.style.display = 'none';
    if (typeof window.initTomSelects === 'function') {
        window.initTomSelects(wrap);
    }
});
</script>
@endpush
@endonce
@endif
