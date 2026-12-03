@props([
    'pet' => null,
    'pets' => [],
    'name' => 'pet_id',
    'id' => 'pet_id',
    'label' => 'Pet *',
    'required' => true,
    'allowSwitch' => true,
    'selectedId' => null,
])
@php
    $resolvedPet = $pet;
    $resolvedId = old($name, $selectedId ?? $resolvedPet?->id ?? '');
    if (!$resolvedPet && $resolvedId) {
        $resolvedPet = collect($pets)->firstWhere('id', (int) $resolvedId)
            ?? \App\Models\Pet::with('tutors')->find((int) $resolvedId);
    }
    if ($resolvedPet && !$resolvedPet->relationLoaded('tutors')) {
        $resolvedPet->load('tutors');
    }
    // Só trava automaticamente quando um pet específico foi herdado do contexto aberto (ou edição)
    $isLockedContext = (bool) ($pet !== null && $resolvedPet !== null && (string) $resolvedId === (string) $resolvedPet->id);
    $uid = $id . '_ctx_' . substr(md5($id . $name), 0, 6);
    $tutor = $resolvedPet?->tutors?->first();
@endphp

<div class="form-group pet-context-field" id="{{ $uid }}_root">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <label for="{{ $id }}" class="mb-0">{{ $label }}</label>
        @if($isLockedContext && $allowSwitch)
            <button type="button" class="btn btn-link btn-xs p-0 text-muted js-unlock-pet-ctx" data-target="{{ $uid }}" title="Escolher outro animal diferente da ficha atual">
                <i class="fas fa-exchange-alt mr-1"></i>Trocar animal
            </button>
        @endif
    </div>

    @if($isLockedContext)
        {{-- Card de Cadastro em Foco (herdado automaticamente da ficha aberta) --}}
        <div id="{{ $uid }}_locked_card" class="border rounded px-3 py-2 d-flex align-items-center justify-content-between" style="background: #f0f7f2; border-color: #82b594 !important;">
            <div class="d-flex align-items-center" style="min-width: 0;">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center mr-2 flex-shrink-0" style="width: 36px; height: 36px; background: #455e36; color: #fff;">
                    <i class="fas fa-paw"></i>
                </div>
                <div style="min-width: 0;">
                    <div class="font-weight-bold text-dark text-truncate">
                        {{ $resolvedPet->name }}
                        <span class="badge badge-success ml-1" style="font-size: 0.7rem; font-weight: 500;">Cadastro em foco</span>
                    </div>
                    <div class="small text-muted text-truncate">
                        {{ ucfirst((string) ($resolvedPet->species ?? '')) }}@if($resolvedPet->breed) • {{ $resolvedPet->breed }}@endif@if($resolvedPet->age) • {{ $resolvedPet->age }}@endif
                        @if($tutor)
                            <span class="ml-1">| <strong>Tutor:</strong> {{ $tutor->name }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <input type="hidden"
                   name="{{ $name }}"
                   id="{{ $id }}"
                   value="{{ $resolvedPet->id }}"
                   data-species="{{ $resolvedPet->species ?? '' }}"
                   data-locked-pet="1">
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
                @foreach($pets as $p)
                    <option value="{{ $p->id }}" data-species="{{ $p->species ?? '' }}" {{ (string) $resolvedId === (string) $p->id ? 'selected' : '' }}>
                        {{ $p->name }} - {{ $p->tutors->first()->name ?? 'Sem tutor' }}
                    </option>
                @endforeach
                @if($resolvedPet && !collect($pets)->contains('id', $resolvedPet->id))
                    <option value="{{ $resolvedPet->id }}" data-species="{{ $resolvedPet->species ?? '' }}" selected>
                        {{ $resolvedPet->name }} - {{ $tutor?->name ?? 'Sem tutor' }}
                    </option>
                @endif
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
    const btn = e.target.closest('.js-unlock-pet-ctx');
    if (!btn) return;
    const uid = btn.dataset.target;
    const card = document.getElementById(uid + '_locked_card');
    const wrap = document.getElementById(uid + '_select_wrap');
    if (!card || !wrap) return;

    const hidden = card.querySelector('input[type="hidden"]');
    const sel = wrap.querySelector('select');
    if (hidden && sel) {
        const origName = sel.dataset.originalName || hidden.name;
        const origId = sel.dataset.originalId || hidden.id;
        hidden.disabled = true;
        hidden.removeAttribute('name');
        hidden.id = origId + '_locked_hidden';
        sel.name = origName;
        sel.id = origId;
        sel.required = true;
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
