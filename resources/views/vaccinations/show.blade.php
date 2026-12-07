@extends('layouts.adminlte', ['title' => $vaccination->record_type_label . ' — ' . ($vaccination->pet->name ?? '')])

@section('content')
@php
    $st = $vaccination->status ?? 'applied';
    $resolvedReturnTo = $returnTo ?? request('return_to');
    $backUrl = safe_return_to($resolvedReturnTo, route('vaccinations.index'), $vaccination->pet_id, 'card-vacinas');
    $editUrl = route('vaccinations.edit', $vaccination) . ($resolvedReturnTo ? '?return_to=' . urlencode($resolvedReturnTo) : '');
@endphp
<div class="row justify-content-center">
    <div class="col-md-10">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas {{ $vaccination->is_vaccine ? 'fa-syringe' : 'fa-shield-virus' }} mr-1"></i>
                    {{ $vaccination->vaccine }}
                    <span class="badge badge-{{ $vaccination->record_type_badge }} ml-2">{{ $vaccination->record_type_label }}</span>
                    <span class="badge badge-{{ $vaccination->status_badge }} ml-1">{{ $vaccination->status_label }}</span>
                    @if($vaccination->is_overdue)
                        <span class="badge badge-danger ml-1">Atrasada</span>
                    @endif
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
                    <a href="{{ $editUrl }}" class="btn btn-primary btn-sm mr-1"><i class="fas fa-edit"></i> Editar</a>
                    <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> {{ $resolvedReturnTo === 'pet' ? 'Voltar à Ficha' : 'Voltar' }}</a>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Animal</small>
                        <p class="font-weight-bold">
                            @if($vaccination->pet)
                                <a href="{{ route('pets.show', $vaccination->pet) }}">{{ $vaccination->pet->name }}</a>
                            @else - @endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Classificação</small>
                        <p>
                            <span class="badge badge-{{ $vaccination->record_type_badge }}">{{ $vaccination->record_type_label }}</span>
                            @if($vaccination->parasite_subtype_label)
                                <br><small class="text-muted">{{ $vaccination->parasite_subtype_label }}</small>
                            @endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">{{ $vaccination->is_vaccine ? 'Laboratório' : 'Princípio Ativo' }}</small>
                        <p>{{ $vaccination->is_vaccine ? ($vaccination->laboratory ?? '-') : ($vaccination->active_ingredient ?: ($vaccination->laboratory ?? '-')) }}</p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Dose / Lote</small>
                        <p>{{ $vaccination->dose ?: '-' }} @if($vaccination->batch ?? $vaccination->lot) / Lote: {{ $vaccination->batch ?? $vaccination->lot }} @endif</p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Data de Aplicação</small>
                        <p>{{ $vaccination->date ? $vaccination->date->format('d/m/Y') : ($st === 'scheduled' ? 'Ainda não aplicada' : '-') }}</p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Data Prevista (Série)</small>
                        <p>{{ $vaccination->scheduled_date ? $vaccination->scheduled_date->format('d/m/Y') : '-' }}</p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Próxima Dose / Reforço</small>
                        <p>{{ $vaccination->next_date ? $vaccination->next_date->format('d/m/Y') : '-' }}</p>
                    </div>
                    <div class="col-md-3">
                        <small class="text-muted text-uppercase">Veterinário</small>
                        <p>{{ $vaccination->vet->name ?? '-' }}</p>
                    </div>
                </div>

                @if($vaccination->cancellation_reason)
                    <div class="alert alert-secondary py-2"><strong>Motivo do cancelamento:</strong> {{ $vaccination->cancellation_reason }}</div>
                @endif

                @if($vaccination->notes)
                <hr>
                <small class="text-muted text-uppercase">Observações</small>
                <div class="p-3 bg-light rounded border mt-1">{!! $vaccination->notes !!}</div>
                @endif

                @if(isset($series) && $series->count() > 1)
                <hr>
                <h5><i class="fas fa-calendar-check mr-1 text-info"></i> Aplicações Programadas desta Série ({{ $series->count() }})</h5>
                <table class="table table-sm table-bordered mt-2">
                    <thead>
                        <tr>
                            <th>Etapa</th>
                            <th>Situação</th>
                            <th>Data Prevista</th>
                            <th>Data Realizada</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($series as $item)
                        <tr class="{{ $item->id === $vaccination->id ? 'table-active' : '' }}">
                            <td><strong>{{ $item->sequence_number }}/{{ $item->sequence_total }}</strong></td>
                            <td>
                                <span class="badge badge-{{ $item->status_badge }}">{{ $item->status_label }}</span>
                                @if($item->is_overdue)<span class="badge badge-danger ml-1">Atrasada</span>@endif
                            </td>
                            <td>{{ $item->scheduled_date ? $item->scheduled_date->format('d/m/Y') : '-' }}</td>
                            <td>{{ $item->date ? $item->date->format('d/m/Y') : '-' }}</td>
                            <td>
                                <a href="{{ route('vaccinations.show', $item) }}" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> Abrir</a>
                                <a href="{{ route('vaccinations.edit', $item) }}" class="btn btn-xs btn-primary"><i class="fas fa-edit"></i> Editar</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                @endif
            </div>
        </div>
    </div>
</div>

@if($st === 'scheduled')
<!-- Modal Confirmar Aplicação -->
<div class="modal fade" id="confirmAppModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form action="{{ route('vaccinations.confirm', $vaccination) }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-check-circle mr-1"></i> Confirmar Aplicação Realizada</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Confirme a data efetiva em que <strong>{{ $vaccination->vaccine }}</strong> ({{ $vaccination->record_type_label }}) foi aplicado em <strong>{{ $vaccination->pet->name ?? '' }}</strong>:</p>
                <div class="form-group">
                    <label>Data Efetiva da Aplicação *</label>
                    <input type="date" name="application_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="form-group">
                    <label>Veterinário</label>
                    <select name="vet_id" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach(($veterinarians ?? []) as $vet)
                            <option value="{{ $vet->id }}" {{ ($vaccination->vet_id ?? auth()->id()) == $vet->id ? 'selected' : '' }}>{{ $vet->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Lote (opcional)</label>
                    <input type="text" name="batch" class="form-control" value="{{ $vaccination->batch }}">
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
        <form action="{{ route('vaccinations.reschedule', $vaccination) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fas fa-calendar-alt mr-1"></i> Reagendar Aplicação Futura</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Nova Data Prevista *</label>
                    <input type="date" name="scheduled_date" class="form-control" value="{{ $vaccination->scheduled_date?->format('Y-m-d') }}" required>
                </div>
                @if($vaccination->schedule_group_id)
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
        <form action="{{ route('vaccinations.cancel', $vaccination) }}" method="POST" class="modal-content">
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
