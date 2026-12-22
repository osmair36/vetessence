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
                    <button type="button" onclick="openManualNotifyModal('vaccination', {{ $vaccination->id }}, '{{ addslashes(($vaccination->pet->name ?? '') . ' - ' . $vaccination->vaccine) }}', '')" class="btn bg-teal text-white btn-sm mr-1" title="Marcar como Notificado Manualmente">
                        <i class="fas fa-user-check mr-1"></i> Notificado Manualmente
                    </button>
                    <a href="{{ $editUrl }}" class="btn btn-primary btn-sm mr-1"><i class="fas fa-edit"></i> Editar</a>
                    <form action="{{ route('vaccinations.destroy', $vaccination) }}" method="POST" class="d-inline mr-1" onsubmit="return confirm('Tem certeza que deseja excluir este registro de {{ addslashes($vaccination->vaccine) }}? Esta ação não pode ser desfeita.')">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="return_to" value="{{ $resolvedReturnTo }}">
                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Excluir</button>
                    </form>
                    <a href="{{ $backUrl }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> {{ $resolvedReturnTo === 'pet' ? 'Voltar à Ficha' : 'Voltar' }}</a>
                </div>
            </div>
            <div class="card-body">
                {{-- Ajuste manual rápido de situação/status --}}
                <div class="p-2 mb-3 rounded border bg-light d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
                    <div class="small">
                        <strong><i class="fas fa-exchange-alt text-primary mr-1"></i> Situação atual:</strong>
                        <span class="badge badge-{{ $vaccination->status_badge }} ml-1">{{ $vaccination->status_label }}</span>
                    </div>
                    <form action="{{ route('vaccinations.update-status', $vaccination) }}" method="POST" class="form-inline" style="gap: 6px;">
                        @csrf
                        @method('PATCH')
                        <label for="quick_manual_status" class="small text-muted mb-0 mr-1">Alterar situação:</label>
                        <select name="manual_status" id="quick_manual_status" class="form-control form-control-sm">
                            @foreach(\App\Models\Vaccination::MANUAL_STATUS_OPTIONS as $stKey => $stLabel)
                                <option value="{{ $stKey }}" {{ $vaccination->effective_manual_status === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="fas fa-check mr-1"></i> Salvar Situação
                        </button>
                    </form>
                </div>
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

                {{-- Histórico de Notificações ao Tutor (Manual e WhatsApp) --}}
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0"><i class="fas fa-bell mr-1 text-teal"></i> Histórico de Notificações ao Tutor ({{ $vaccination->reminders->count() }})</h5>
                    <div>
                        @include('vaccination-center._contact_status_badge', [
                            'reminders' => $vaccination->reminders,
                            'lastContactAt' => $vaccination->last_contact_at,
                            'lastContactNotes' => $vaccination->last_contact_notes,
                            'showUndo' => false,
                        ])
                    </div>
                </div>
                @if($vaccination->reminders->count() > 0)
                    <table class="table table-sm table-bordered mb-0">
                        <thead>
                            <tr>
                                <th>Data / Hora</th>
                                <th>Canal</th>
                                <th>Situação</th>
                                <th>Responsável</th>
                                <th>Detalhes</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($vaccination->reminders->sortByDesc('id') as $rem)
                            <tr>
                                <td>{{ ($rem->sent_at ?? $rem->created_at)?->format('d/m/Y \à\s H:i') }}</td>
                                <td>
                                    @if($rem->is_manual_notification)
                                        <span class="badge bg-teal text-white"><i class="fas fa-user-check mr-1"></i>Manual ({{ $rem->destination ?: 'Clínica' }})</span>
                                    @else
                                        <span class="badge badge-success"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</span>
                                    @endif
                                </td>
                                <td><span class="badge badge-{{ $rem->status_badge }}">{{ $rem->status_label }}</span></td>
                                <td>{{ $rem->sentByUser?->name ?? 'Automático' }}</td>
                                <td class="small">
                                    {{ $rem->message_body ?: '-' }}
                                    @if($rem->cancelled_reason)
                                        <br><span class="text-danger">Cancelado: {{ $rem->cancelled_reason }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($rem->is_manual_notification && $rem->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED)
                                        <form action="{{ route('vaccination-center.manual-notify.undo', $rem) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-secondary" onclick="return confirm('Desfazer esta marcação manual? O histórico de auditoria será preservado.')">
                                                <i class="fas fa-undo"></i> Desfazer
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="text-muted small mb-0">Nenhuma notificação registrada ainda para este item.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@include('vaccination-center._modals')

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
                @php
                    $hasSubsequentScheduled = isset($series) && $series->contains(fn ($s) => $s->id !== $vaccination->id && ($s->status ?? 'applied') === 'scheduled' && ($vaccination->sequence_number === null || $s->sequence_number > $vaccination->sequence_number));
                @endphp
                @if($hasSubsequentScheduled)
                <div class="custom-control custom-checkbox mt-2">
                    <input type="checkbox" name="shift_subsequent" value="1" class="custom-control-input" id="confirm_shift_subsequent" checked>
                    <label class="custom-control-label small" for="confirm_shift_subsequent">
                        Recalcular automaticamente as datas das próximas doses restantes desta série caso a data efetiva seja diferente da prevista ({{ $vaccination->scheduled_date?->format('d/m/Y') }})
                    </label>
                </div>
                @endif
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
