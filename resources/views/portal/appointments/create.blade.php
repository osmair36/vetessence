@extends('portal.layouts.app', ['title' => 'Agendar Consulta'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $preselectedPetId = old('pet_id', request()->query('pet_id'));
    $preselectedReason = old('reason', request()->query('reason'));
@endphp

<div class="mb-4">
    <a href="{{ route('portal.appointments.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para Agendamentos
    </a>
</div>

<div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
    <h1 class="text-2xl font-bold text-gray-800 mb-2 flex items-center gap-2.5">
        <i class="fas fa-calendar-plus" style="color: {{ $primary }}" aria-hidden="true"></i>
        <span>Novo Agendamento</span>
    </h1>
    <p class="text-sm text-[#5C6760] mb-6">
        Escolha o pet, a unidade, o tipo de atendimento, o profissional e um horário disponível na agenda da clínica.
    </p>

    @if($pets->isEmpty())
        <div class="rounded-xl bg-amber-50 border border-amber-200 p-5 text-sm text-amber-800">
            <p class="font-medium mb-3">Você ainda não possui nenhum pet ativo cadastrado.</p>
            <a href="{{ route('portal.pets.create') }}" class="inline-flex items-center gap-2 px-4 py-2 min-h-[44px] rounded-xl text-white font-semibold" style="background: {{ $primary }}">
                <i class="fas fa-plus" aria-hidden="true"></i> Cadastrar Pet Agora
            </a>
        </div>
    @else
        <form id="bookingForm" method="POST" action="{{ route('portal.appointments.store') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="time" id="selected_time_input" value="{{ old('time') }}">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="pet_id">Pet *</label>
                    <select name="pet_id" id="pet_id" required
                            @error('pet_id') aria-invalid="true" aria-describedby="pet_id-error" @enderror
                            class="w-full rounded-xl border border-gray-400 px-3.5 py-2.5 min-h-[44px] text-sm bg-white">
                        <option value="">Selecione um pet</option>
                        @foreach($pets as $pet)
                            <option value="{{ $pet->id }}" {{ (string) $preselectedPetId === (string) $pet->id ? 'selected' : '' }}>
                                {{ $pet->name }} ({{ $pet->species_label }})
                            </option>
                        @endforeach
                    </select>
                    @error('pet_id')<p id="pet_id-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="type">Tipo de atendimento *</label>
                    <select name="type" id="type" required
                            @error('type') aria-invalid="true" aria-describedby="type-error" @enderror
                            class="w-full rounded-xl border border-gray-400 px-3.5 py-2.5 min-h-[44px] text-sm bg-white">
                        @foreach($allowedTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ old('type', 'consulta') === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                    @error('type')<p id="type-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="branch_id">Unidade *</label>
                    <select name="branch_id" id="branch_id" required
                            @error('branch_id') aria-invalid="true" aria-describedby="branch_id-error" @enderror
                            class="w-full rounded-xl border border-gray-400 px-3.5 py-2.5 min-h-[44px] text-sm bg-white">
                        <option value="">Selecione uma unidade</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" {{ (string) old('branch_id', $branches->count() === 1 ? $branches->first()->id : '') === (string) $branch->id ? 'selected' : '' }}>
                                {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('branch_id')<p id="branch_id-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="border-t border-gray-100 pt-5">
                <h2 class="text-base font-bold text-gray-800 mb-3">Data, Profissional e Horário</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="date">Data *</label>
                        <input type="date" name="date" id="date" required
                               value="{{ old('date') }}"
                               min="{{ today()->toDateString() }}"
                               max="{{ $maxAdvanceDate }}"
                               @error('date') aria-invalid="true" aria-describedby="date-error" @enderror
                               class="w-full rounded-xl border border-gray-400 px-3.5 py-2.5 min-h-[44px] text-sm">
                        @error('date')<p id="date-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="vet_id">Veterinário *</label>
                        <select name="vet_id" id="vet_id" required
                                @error('vet_id') aria-invalid="true" aria-describedby="vet_id-error" @enderror
                                class="w-full rounded-xl border border-gray-400 px-3.5 py-2.5 min-h-[44px] text-sm bg-white">
                            <option value="">Escolha a unidade e a data</option>
                        </select>
                        @error('vet_id')<p id="vet_id-error" role="alert" class="mt-1 text-xs font-medium text-[#9B2C2C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <fieldset id="slotsContainer" class="hidden mt-4 border-0 p-0">
                    <legend class="block text-sm font-medium text-gray-700 mb-2">Horários disponíveis *</legend>
                    <div id="slotsLiveStatus" class="sr-only" role="status" aria-live="polite"></div>
                    <div id="slotsGrid" class="grid grid-cols-3 sm:grid-cols-4 gap-2.5"></div>
                </fieldset>

                <div id="noSlotsMessage" role="status" aria-live="polite" class="hidden mt-4 text-sm text-amber-800 bg-amber-50 border border-amber-200 p-3.5 rounded-xl">
                    Nenhum horário disponível para esta data e profissional.
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="reason">Motivo / Observações</label>
                <textarea name="reason" id="reason" rows="3" maxlength="500"
                          class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm"
                          placeholder="Descreva brevemente o motivo da consulta ou sintomas...">{{ $preselectedReason }}</textarea>
            </div>

            <button type="submit" id="submitBtn" disabled
                    class="w-full py-3.5 px-5 rounded-xl text-white font-semibold text-base shadow-sm hover:opacity-95 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                    style="background: {{ $primary }}">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <span>Confirmar Agendamento</span>
            </button>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const branchSelect = document.getElementById('branch_id');
    const dateInput = document.getElementById('date');
    const vetSelect = document.getElementById('vet_id');
    const slotsContainer = document.getElementById('slotsContainer');
    const slotsGrid = document.getElementById('slotsGrid');
    const noSlotsMessage = document.getElementById('noSlotsMessage');
    const submitBtn = document.getElementById('submitBtn');
    const timeHidden = document.getElementById('selected_time_input');
    if (!branchSelect || !dateInput) return;

    let dateDebounce = null;
    let vetsAbort = null;
    let slotsAbort = null;

    function isCompleteIsoDate(val) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) return false;
        const year = parseInt(val.slice(0, 4), 10);
        return year >= 2020 && year <= 2100;
    }

    function resetSlots() {
        slotsContainer.classList.add('hidden');
        noSlotsMessage.classList.add('hidden');
        slotsGrid.innerHTML = '';
        timeHidden.value = '';
        submitBtn.disabled = true;
    }

    async function loadAvailableVets(date, branchId) {
        resetSlots();
        if (!branchId || !isCompleteIsoDate(date)) return;
        if (vetsAbort) vetsAbort.abort();
        vetsAbort = new AbortController();

        vetSelect.innerHTML = '<option value="">Carregando profissionais...</option>';
        try {
            const params = new URLSearchParams({ date, branch_id: branchId });
            const res = await fetch(`{{ route('portal.vet-availability.available-vets') }}?${params}`, {
                headers: { 'Accept': 'application/json' },
                signal: vetsAbort.signal
            });
            const data = await res.json();
            if (!res.ok) {
                vetSelect.innerHTML = '<option value="">Informe uma data válida</option>';
                return;
            }
            if (!data.vets || data.vets.length === 0) {
                vetSelect.innerHTML = '<option value="">Nenhum profissional disponível nesta data</option>';
                return;
            }
            vetSelect.innerHTML = '<option value="">Selecione um veterinário</option>';
            data.vets.forEach(function (vet) {
                const opt = document.createElement('option');
                opt.value = vet.id;
                opt.textContent = vet.name + (vet.crmv ? ' — CRMV ' + vet.crmv : '');
                vetSelect.appendChild(opt);
            });
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            vetSelect.innerHTML = '<option value="">Erro ao carregar profissionais</option>';
        }
    }

    async function loadSlots(vetId, date, branchId) {
        resetSlots();
        if (!vetId || !isCompleteIsoDate(date)) return;
        if (slotsAbort) slotsAbort.abort();
        slotsAbort = new AbortController();

        try {
            const params = new URLSearchParams({ vet_id: vetId, date, branch_id: branchId || '' });
            const res = await fetch(`{{ route('portal.vet-availability.vet-slots') }}?${params}`, {
                headers: { 'Accept': 'application/json' },
                signal: slotsAbort.signal
            });
            const data = await res.json();
            if (!res.ok || !data.slots || data.slots.length === 0) {
                noSlotsMessage.textContent = 'Nenhum horário disponível para esta data e profissional.';
                noSlotsMessage.classList.remove('hidden');
                return;
            }

            data.slots.forEach(function (slot) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'px-3 py-2.5 text-sm font-medium border border-gray-300 rounded-xl hover:bg-gray-50 transition text-center';
                btn.textContent = slot.label;
                btn.dataset.time = slot.time;
                btn.addEventListener('click', function () {
                    slotsGrid.querySelectorAll('button').forEach(function (b) {
                        b.classList.remove('text-white', 'border-transparent');
                        b.style.background = '';
                    });
                    btn.classList.add('text-white', 'border-transparent');
                    btn.style.background = '{{ $primary }}';
                    timeHidden.value = slot.time;
                    submitBtn.disabled = false;
                });
                slotsGrid.appendChild(btn);
            });

            slotsContainer.classList.remove('hidden');
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            noSlotsMessage.textContent = 'Erro ao consultar horários. Tente novamente.';
            noSlotsMessage.classList.remove('hidden');
        }
    }

    branchSelect.addEventListener('change', function () {
        if (isCompleteIsoDate(dateInput.value)) {
            loadAvailableVets(dateInput.value, branchSelect.value);
        }
    });

    dateInput.addEventListener('change', function () {
        clearTimeout(dateDebounce);
        const val = (dateInput.value || '').trim();
        if (!isCompleteIsoDate(val)) return;
        dateDebounce = setTimeout(function () {
            loadAvailableVets(val, branchSelect.value);
        }, 250);
    });

    vetSelect.addEventListener('change', function () {
        if (vetSelect.value && isCompleteIsoDate(dateInput.value)) {
            loadSlots(vetSelect.value, dateInput.value, branchSelect.value);
        }
    });
})();
</script>
@endpush
