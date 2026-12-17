@extends('portal.layouts.app', ['title' => 'Agendamento — ' . ($appointment->pet->name ?? '')])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $canConfirm = $appointment->canBeConfirmedByTutor();
    $canModify = $appointment->canBeModifiedByTutor();
@endphp

<div class="mb-5">
    <a href="{{ route('portal.appointments.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para Agendamentos
    </a>
</div>

<div class="max-w-2xl mx-auto space-y-6">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
        <div class="flex items-start justify-between gap-4 pb-5 border-b border-gray-100">
            <div class="flex items-center gap-4">
                @if($appointment->pet && $appointment->pet->photo_url)
                    <img src="{{ $appointment->pet->photo_url }}" alt="{{ $appointment->pet->name }}" width="64" height="64" loading="lazy" decoding="async" class="w-16 h-16 rounded-full object-cover border shrink-0">
                @else
                    <div class="w-16 h-16 rounded-full bg-gray-100 flex items-center justify-center shrink-0" aria-hidden="true">
                        <i class="fas fa-paw text-2xl" style="color: {{ $primary }}" aria-hidden="true"></i>
                    </div>
                @endif
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">{{ $appointment->pet->name ?? 'Pet' }}</h1>
                    <p class="text-sm text-gray-500">{{ $appointment->type_label }}</p>
                </div>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $appointment->status === 'confirmed' ? 'bg-green-100 text-green-800' : ($appointment->status === 'cancelled' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800') }}">
                {{ $appointment->status_label }}
            </span>
        </div>

        <div class="divide-y divide-gray-100 text-sm mt-2">
            <div class="flex justify-between py-3">
                <span class="text-gray-500">Data</span>
                <span class="font-semibold text-gray-800">{{ $appointment->date?->format('d/m/Y') }}</span>
            </div>
            <div class="flex justify-between py-3">
                <span class="text-gray-500">Horário</span>
                <span class="font-semibold text-gray-800">{{ $appointment->time?->format('H:i') }}</span>
            </div>
            <div class="flex justify-between py-3">
                <span class="text-gray-500">Unidade</span>
                <span class="font-semibold text-gray-800">{{ $appointment->branch->name ?? '—' }}</span>
            </div>
            <div class="flex justify-between py-3">
                <span class="text-gray-500">Profissional</span>
                <span class="font-semibold text-gray-800">
                    {{ $appointment->vet->name ?? '—' }}
                    @if($appointment->vet?->formatted_crmv) ({{ $appointment->vet->formatted_crmv }}) @endif
                </span>
            </div>
            @if($appointment->reason)
                <div class="py-3">
                    <span class="text-gray-500 block mb-1">Motivo / Observações</span>
                    <div class="font-medium text-gray-800">{{ strip_tags((string) $appointment->reason) }}</div>
                </div>
            @endif
            @if($appointment->portal_confirmed_at)
                <div class="flex justify-between py-3">
                    <span class="text-gray-500">Presença confirmada em</span>
                    <span class="font-semibold text-green-700">{{ $appointment->portal_confirmed_at->format('d/m/Y H:i') }}</span>
                </div>
            @endif
            @if($appointment->cancellation_reason)
                <div class="py-3">
                    <span class="text-red-600 block text-xs uppercase font-semibold mb-1">Motivo do Cancelamento</span>
                    <div class="text-red-700">{{ $appointment->cancellation_reason }}</div>
                </div>
            @endif
        </div>

        @if(in_array($appointment->status, ['scheduled', 'confirmed'], true))
            <div class="mt-5 rounded-xl bg-blue-50 border border-blue-100 p-4 text-xs text-blue-900">
                <p class="font-semibold mb-1"><i class="fas fa-info-circle mr-1" aria-hidden="true"></i> Orientações pré-atendimento</p>
                <p>Chegue com 10 minutos de antecedência, traga a carteira de vacinação do pet e mantenha cães na guia ou gatos em caixa de transporte.</p>
            </div>
        @endif

        @if($canConfirm || $canModify)
            <div class="mt-6 pt-5 border-t border-gray-100 flex flex-wrap gap-3">
                @if($canConfirm)
                    <form method="POST" action="{{ route('portal.appointments.confirm', $appointment->id) }}" class="m-0">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 min-h-[44px] rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition" style="background: {{ $primary }}">
                            <i class="fas fa-check-circle" aria-hidden="true"></i> Confirmar Presença
                        </button>
                    </form>
                @endif

                @if($canModify)
                    <button type="button" id="toggleRescheduleBtn" aria-expanded="false" aria-controls="reschedulePanel"
                            class="inline-flex items-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl border border-gray-300 bg-white text-gray-700 text-sm font-semibold hover:bg-gray-50 transition">
                        <i class="fas fa-calendar-alt" aria-hidden="true"></i> Reagendar
                    </button>
                    <button type="button" id="toggleCancelBtn" aria-expanded="false" aria-controls="cancelPanel"
                            class="inline-flex items-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-semibold hover:bg-red-100 transition">
                        <i class="fas fa-times-circle" aria-hidden="true"></i> Cancelar
                    </button>
                @endif
            </div>
        @elseif(in_array($appointment->status, ['scheduled', 'confirmed'], true))
            <p class="mt-5 text-xs text-gray-500">
                Alterações ou cancelamentos pelo portal são aceitos com pelo menos {{ $minCancelHours }} hora(s) de antecedência. Caso precise alterar, entre em contato com a clínica.
            </p>
        @endif
    </div>

    @if($canModify)
        {{-- Painel de Reagendamento --}}
        <div id="reschedulePanel" class="hidden bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-calendar-alt" style="color: {{ $primary }}" aria-hidden="true"></i> Reagendar Atendimento
            </h2>
            <form method="POST" action="{{ route('portal.appointments.reschedule', $appointment->id) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $appointment->branch_id }}">
                <input type="hidden" name="vet_id" id="reschedule_vet_id" value="{{ $appointment->vet_id }}">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="reschedule_date">Nova data *</label>
                        <input type="date" name="date" id="reschedule_date" required
                               min="{{ today()->toDateString() }}" max="{{ $maxAdvanceDate }}"
                               class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 min-h-[44px] text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1" for="reschedule_time">Novo horário *</label>
                        <select name="time" id="reschedule_time" required class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 min-h-[44px] text-sm bg-white">
                            <option value="">Selecione primeiro uma data</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl text-white text-sm font-semibold" style="background: {{ $primary }}">
                        Salvar Novo Horário
                    </button>
                </div>
            </form>
        </div>

        {{-- Painel de Cancelamento --}}
        <div id="cancelPanel" class="hidden bg-white rounded-2xl shadow-sm border border-red-100 p-6">
            <h2 class="text-lg font-bold text-red-700 mb-3 flex items-center gap-2">
                <i class="fas fa-times-circle" aria-hidden="true"></i> Cancelar Agendamento
            </h2>
            <form method="POST" action="{{ route('portal.appointments.cancel', $appointment->id) }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="cancel_reason">Motivo do cancelamento *</label>
                    <input type="text" name="reason" id="cancel_reason" required minlength="3" maxlength="255"
                           class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 min-h-[44px] text-sm"
                           placeholder="Ex.: Imprevisto pessoal, vou reagendar para próxima semana">
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-red-600 text-white text-sm font-semibold hover:bg-red-700">
                        Confirmar Cancelamento
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
@endsection

@push('scripts')
@if($canModify)
<script>
(function () {
    const panels = [
        { btn: document.getElementById('toggleRescheduleBtn'), panel: document.getElementById('reschedulePanel'), focusEl: document.getElementById('reschedule_date') },
        { btn: document.getElementById('toggleCancelBtn'), panel: document.getElementById('cancelPanel'), focusEl: document.getElementById('cancel_reason') }
    ];
    panels.forEach(function (item) {
        if (!item.btn || !item.panel) return;
        item.btn.addEventListener('click', function () {
            const isHidden = item.panel.classList.toggle('hidden');
            item.btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            if (!isHidden && item.focusEl) item.focusEl.focus();
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        panels.forEach(function (item) {
            if (item.panel && !item.panel.classList.contains('hidden')) {
                item.panel.classList.add('hidden');
                if (item.btn) {
                    item.btn.setAttribute('aria-expanded', 'false');
                    item.btn.focus();
                }
            }
        });
    });

    const dateInput = document.getElementById('reschedule_date');
    const timeSelect = document.getElementById('reschedule_time');
    const vetId = document.getElementById('reschedule_vet_id')?.value;
    let debounceTimer = null;
    let controller = null;

    if (!dateInput || !timeSelect) return;

    dateInput.addEventListener('change', function () {
        const val = (dateInput.value || '').trim();
        clearTimeout(debounceTimer);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) return;

        debounceTimer = setTimeout(async function () {
            if (controller) controller.abort();
            controller = new AbortController();
            timeSelect.innerHTML = '<option value="">Consultando horários...</option>';
            try {
                const params = new URLSearchParams({
                    vet_id: vetId,
                    date: val,
                    branch_id: '{{ $appointment->branch_id }}',
                    exclude_appointment_id: '{{ $appointment->id }}'
                });
                const res = await fetch(`{{ route('portal.vet-availability.vet-slots') }}?${params}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal
                });
                const data = await res.json();
                if (!res.ok || !data.slots || data.slots.length === 0) {
                    timeSelect.innerHTML = '<option value="">Nenhum horário disponível nesta data</option>';
                    return;
                }
                timeSelect.innerHTML = '<option value="">Selecione um horário...</option>';
                data.slots.forEach(function (s) {
                    const opt = document.createElement('option');
                    opt.value = s.time;
                    opt.textContent = s.label;
                    timeSelect.appendChild(opt);
                });
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                timeSelect.innerHTML = '<option value="">Erro ao consultar horários</option>';
            }
        }, 250);
    });
})();
</script>
@endif
@endpush
