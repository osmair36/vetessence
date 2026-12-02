@extends('layouts.adminlte', ['title' => 'Controle Parasitário — Detalhes'])

@section('content')
@php
    $st = $parasiteControl->status ?? 'applied';
    $typeLabels = ['flea' => 'Pulga', 'tick' => 'Carrapato', 'heartworm' => 'Verme do Coração', 'intestinal' => 'Vermífugo', 'combination' => 'Combinado'];
    $backUrl = safe_return_to($returnTo ?? request('return_to'), route('parasite-controls.index'), $parasiteControl->pet_id, 'card-parasitario');
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-shield-virus mr-1"></i> {{ $parasiteControl->product_name }}
            <span class="badge badge-{{ $st === 'applied' ? 'success' : ($st === 'scheduled' ? 'info' : 'secondary') }} ml-2">
                {{ $parasiteControl->status_label }}
            </span>
        </h3>
        <div class="card-tools">
            @if($st === 'scheduled')
                <button type="button" class="btn btn-success btn-sm mr-1" data-toggle="modal" data-target="#confirmAppModal">
                    <i class="fas fa-check mr-1"></i> Confirmar Aplicação
                </button>
                <button type="button" class="btn btn-warning btn-sm mr-1" data-toggle="modal" data-target="#rescheduleAppModal">
                    <i class="fas fa-calendar-alt mr-1"></i> Reagendar
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm mr-1" data-toggle="modal" data-target="#cancelAppModal">
                    <i class="fas fa-ban mr-1"></i> Cancelar
                </button>
            @endif
            <a href="{{ route('parasite-controls.edit', $parasiteControl) }}" class="btn btn-primary btn-sm mr-1"><i class="fas fa-edit"></i> Editar</a>
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3"><strong>Animal:</strong><p><a href="{{ route('pets.show', $parasiteControl->pet) }}">{{ $parasiteControl->pet->name ?? '-' }}</a></p></div>
            <div class="col-md-3"><strong>Tipo:</strong><p>{{ $typeLabels[$parasiteControl->type] ?? $parasiteControl->type }}</p></div>
            <div class="col-md-3"><strong>Princípio Ativo:</strong><p>{{ $parasiteControl->active_ingredient ?: '-' }}</p></div>
            <div class="col-md-3"><strong>Dosagem / Lote:</strong><p>{{ $parasiteControl->dose ?: '-' }} @if($parasiteControl->batch) / Lote: {{ $parasiteControl->batch }} @endif</p></div>
        </div>
        <div class="row">
            <div class="col-md-3"><strong>Data Aplicação:</strong><p>{{ $parasiteControl->application_date ? $parasiteControl->application_date->format('d/m/Y') : 'Ainda não aplicada' }}</p></div>
            <div class="col-md-3"><strong>Data Prevista:</strong><p>{{ $parasiteControl->scheduled_date ? $parasiteControl->scheduled_date->format('d/m/Y') : '-' }}</p></div>
            <div class="col-md-3"><strong>Próxima Dose:</strong><p>{{ $parasiteControl->next_due_date ? $parasiteControl->next_due_date->format('d/m/Y') : '-' }}</p></div>
            <div class="col-md-3"><strong>Veterinário:</strong><p>{{ $parasiteControl->vet->name ?? '-' }}</p></div>
        </div>
        @if($parasiteControl->cancellation_reason)
            <div class="alert alert-secondary py-2"><strong>Motivo do cancelamento:</strong> {{ $parasiteControl->cancellation_reason }}</div>
        @endif
        @if($parasiteControl->notes)
            <div class="p-3 bg-light rounded border mt-2">
                <strong>Observações:</strong>
                <div class="mt-1">{!! $parasiteControl->notes !!}</div>
            </div>
        @endif

        @if(isset($series) && $series->count() > 1)
        <hr>
        <h5><i class="fas fa-calendar-check mr-1 text-info"></i> Aplicações Programadas desta Série ({{ $series->count() }})</h5>
        <table class="table table-sm table-bordered mt-2">
            <thead>
                <tr>
                    <th>Etapa</th>
                    <th>Status</th>
                    <th>Data Prevista</th>
                    <th>Data Realizada</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($series as $item)
                <tr class="{{ $item->id === $parasiteControl->id ? 'table-active' : '' }}">
                    <td><strong>{{ $item->sequence_number }}/{{ $item->sequence_total }}</strong></td>
                    <td>
                        <span class="badge badge-{{ ($item->status ?? 'applied') === 'applied' ? 'success' : (($item->status ?? 'applied') === 'scheduled' ? 'info' : 'secondary') }}">
                            {{ $item->status_label }}
                        </span>
                    </td>
                    <td>{{ $item->scheduled_date ? $item->scheduled_date->format('d/m/Y') : '-' }}</td>
                    <td>{{ $item->application_date ? $item->application_date->format('d/m/Y') : '-' }}</td>
                    <td>
                        <a href="{{ route('parasite-controls.show', $item) }}" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> Abrir</a>
                        <a href="{{ route('parasite-controls.edit', $item) }}" class="btn btn-xs btn-primary"><i class="fas fa-edit"></i> Editar</a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>

@if($st === 'scheduled')
<!-- Modal Confirmar Aplicação -->
<div class="modal fade" id="confirmAppModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="{{ route('parasite-controls.confirm', $parasiteControl) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-check-circle mr-1"></i> Confirmar Aplicação Realizada</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Confirme a data efetiva em que <strong>{{ $parasiteControl->product_name }}</strong> foi aplicado em <strong>{{ $parasiteControl->pet->name ?? '' }}</strong>:</p>
                <div class="form-group">
                    <label>Data Efetiva da Aplicação *</label>
                    <input type="date" name="application_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="form-group">
                    <label>Veterinário</label>
                    <select name="vet_id" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach(($veterinarians ?? []) as $vet)
                            <option value="{{ $vet->id }}" {{ ($parasiteControl->vet_id ?? auth()->id()) == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Lote (opcional)</label>
                    <input type="text" name="batch" class="form-control" value="{{ $parasiteControl->batch }}">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check mr-1"></i> Confirmar Aplicação</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reagendar -->
<div class="modal fade" id="rescheduleAppModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="{{ route('parasite-controls.reschedule', $parasiteControl) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fas fa-calendar-alt mr-1"></i> Reagendar Aplicação Futura</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Nova Data Prevista *</label>
                    <input type="date" name="scheduled_date" class="form-control" value="{{ $parasiteControl->scheduled_date?->format('Y-m-d') }}" required>
                </div>
                @if($parasiteControl->schedule_group_id)
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" name="shift_subsequent" value="1" class="custom-control-input" id="shift_subsequent">
                    <label class="custom-control-label small" for="shift_subsequent">Deslocar proporcionalmente as próximas aplicações planejadas desta série</label>
                </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-warning">Salvar Nova Data</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Cancelar -->
<div class="modal fade" id="cancelAppModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="{{ route('parasite-controls.cancel', $parasiteControl) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-ban mr-1"></i> Cancelar Aplicação Futura</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small">O registro será marcado como <strong>Cancelado</strong> sem apagar o histórico do animal.</p>
                <div class="form-group">
                    <label>Motivo (opcional)</label>
                    <input type="text" name="cancellation_reason" class="form-control" placeholder="Ex: Troca de produto / orientação veterinária">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-danger">Confirmar Cancelamento</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
