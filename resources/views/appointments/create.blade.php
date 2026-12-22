@extends('layouts.adminlte', ['title' => ($selectedType ?? request('type')) === 'grooming' ? 'Novo Agendamento — Banho & Tosa' : 'Novo Agendamento'])

@section('content')
@php
    $preType = old('type', $selectedType ?? request('type') ?? '');
    $prePetId = old('pet_id', $selectedPetId ?? request('pet_id') ?? '');
    $isGrooming = $preType === 'grooming';
    $subsByPetJson = ($activeSubscriptions ?? collect())->map(function ($list) {
        return $list->map(fn($s) => [
            'id' => $s->id,
            'label' => ($s->package?->name ?? 'Pacote') . " ({$s->remaining_uses}/{$s->total_uses} restantes)",
        ])->values();
    });
@endphp
<div class="row justify-content-center">
    <div class="col-md-8">
        <form action="{{ route('appointments.store') }}" method="POST">
            @csrf
            <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to') ?? ($isGrooming ? 'grooming' : '')) }}">
            <div class="card">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Clínica *</label>
                                <select name="branch_id" class="form-control" required>
                                    <option value="">Selecione...</option>
                                    @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}" {{ old('branch_id', auth()->user()->branch_id) == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <x-pet-context-field :pet="$selectedPet ?? null" :pets="$pets" :selectedId="$prePetId" id="apt_pet_id" />
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Tipo *</label>
                                <select name="type" id="apt_type" required class="form-control">
                                    <option value="">Selecione...</option>
                                    <option value="consulta" {{ $preType == 'consulta' ? 'selected' : '' }}>Consulta</option>
                                    <option value="retorno" {{ $preType == 'retorno' ? 'selected' : '' }}>Retorno</option>
                                    <option value="emergencia" {{ $preType == 'emergencia' ? 'selected' : '' }}>Emergência</option>
                                    <option value="cirurgia" {{ $preType == 'cirurgia' ? 'selected' : '' }}>Cirurgia</option>
                                    <option value="vacina" {{ $preType == 'vacina' ? 'selected' : '' }}>Vacina</option>
                                    <option value="exame" {{ $preType == 'exame' ? 'selected' : '' }}>Exame</option>
                                    <option value="grooming" {{ $preType == 'grooming' ? 'selected' : '' }}>Banho & Tosa</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6" id="apt_vet_wrap">
                            <div class="form-group">
                                <label>Veterinário <span id="apt_vet_req">*</span></label>
                                <x-tom-select name="vet_id" id="apt_vet_id" :value="old('vet_id', $selectedVetId ?? request('vet_id'))">
                                    @foreach($veterinarians as $vet)
                                    <option value="{{ $vet->id }}" {{ old('vet_id', $selectedVetId ?? request('vet_id')) == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                                    @endforeach
                                </x-tom-select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Sala / Recurso Compartilhado (opcional)</label>
                                <select name="resource_id" id="apt_resource_id" class="form-control">
                                    <option value="">— Sem reserva de sala/equipamento —</option>
                                    @foreach(($resources ?? []) as $res)
                                    <option value="{{ $res->id }}" {{ old('resource_id', $selectedResourceId ?? request('resource_id')) == $res->id ? 'selected' : '' }}>
                                        {{ $res->name }} ({{ $res->typeLabel() }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6" id="apt_groomer_wrap" style="{{ $isGrooming ? '' : 'display:none;' }}">
                            <div class="form-group">
                                <label>Tosador / Banhista</label>
                                <select name="groomer_id" id="apt_groomer_id" class="form-control">
                                    <option value="">Selecione o profissional...</option>
                                    @foreach(($groomers ?? []) as $g)
                                    <option value="{{ $g->id }}" {{ old('groomer_id') == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6" id="apt_package_wrap" style="{{ $isGrooming ? '' : 'display:none;' }}">
                            <div class="form-group">
                                <label>Pacote Ativo do Animal (opcional)</label>
                                <select name="pet_shop_subscription_id" id="apt_subscription_id" class="form-control">
                                    <option value="">— Atendimento avulso (sem pacote) —</option>
                                </select>
                                <small class="form-text text-muted">Ao concluir o banho, a sessão será descontada automaticamente do pacote.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Data *</label>
                                <input type="date" name="date" value="{{ old('date', $selectedDate ?? request('date') ?? date('Y-m-d')) }}" required class="form-control">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Hora *</label>
                                <input type="time" name="time" value="{{ old('time', $selectedTime ?? request('time')) }}" required class="form-control">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Duração (min)</label>
                                <input type="number" name="duration" value="{{ old('duration', 30) }}" min="15" max="480" step="5" class="form-control">
                            </div>
                        </div>
                        @can('schedule.fit-in')
                        <div class="col-12 mb-2">
                            <div class="border rounded p-2 bg-light">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="apt_is_fit_in" name="is_fit_in" value="1" {{ old('is_fit_in') ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold text-warning" for="apt_is_fit_in">
                                        <i class="fas fa-bolt mr-1"></i> Encaixe Autorizado (permite sobreposição na agenda do profissional com justificativa obrigatória)
                                    </label>
                                </div>
                                <input type="text" name="fit_in_reason" class="form-control form-control-sm mt-2" placeholder="Motivo do encaixe (obrigatório se marcado)" value="{{ old('fit_in_reason') }}">
                            </div>
                        </div>
                        @endcan
                        <div class="col-12">
                            <div class="form-group">
                                <label>Motivo/Observações</label>
                                <textarea name="reason" rows="3" class="wysiwyg form-control @error('reason') is-invalid @enderror">{{ old('reason') }}</textarea>
                                @error('reason')<span class="invalid-feedback">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        <div class="col-12">
                            <label>Serviços</label>
                            <div class="row">
                                @foreach($services as $service)
                                <div class="col-md-4 mb-1">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" name="services[]" value="{{ $service->id }}" class="custom-control-input" id="svc-{{ $service->id }}">
                                        <label class="custom-control-label" for="svc-{{ $service->id }}">
                                            {{ $service->name }} <small class="text-muted">R$ {{ number_format($service->price, 2, ',', '.') }}</small>
                                        </label>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer text-right">
                    <a href="{{ $isGrooming ? route('grooming-board.index') : route('appointments.index') }}" class="btn btn-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Agendar</button>
                </div>
            </div>
        </form>
    </div>
</div>
@push('scripts')
<script>
(function() {
    const subsByPet = @json($subsByPetJson);
    const typeEl = document.getElementById('apt_type');
    const petEl = document.getElementById('apt_pet_id');
    const groomerWrap = document.getElementById('apt_groomer_wrap');
    const pkgWrap = document.getElementById('apt_package_wrap');
    const vetReq = document.getElementById('apt_vet_req');
    const subSelect = document.getElementById('apt_subscription_id');

    function syncTypeUI() {
        const isGroom = typeEl && typeEl.value === 'grooming';
        if (groomerWrap) groomerWrap.style.display = isGroom ? '' : 'none';
        if (pkgWrap) pkgWrap.style.display = isGroom ? '' : 'none';
        if (vetReq) vetReq.style.display = isGroom ? 'none' : '';
    }

    function syncPetSubscriptions() {
        if (!subSelect || !petEl) return;
        const list = subsByPet[petEl.value] || [];
        subSelect.innerHTML = '<option value="">— Atendimento avulso (sem pacote) —</option>';
        list.forEach(function(item) {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = item.label;
            subSelect.appendChild(opt);
        });
    }

    if (typeEl) {
        typeEl.addEventListener('change', syncTypeUI);
        syncTypeUI();
    }
    if (petEl) {
        petEl.addEventListener('change', syncPetSubscriptions);
        setTimeout(syncPetSubscriptions, 100);
    }
})();
</script>
@endpush
@endsection
