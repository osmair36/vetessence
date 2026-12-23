@extends('layouts.adminlte', ['title' => $pet->name])

@section('content')
<div class="mb-3 d-flex justify-content-between align-items-center">
    <a href="{{ route('pets.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i> Voltar para lista
    </a>
    <div>
        <a href="{{ route('pets.print', $pet) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
            <i class="fas fa-print mr-1"></i> Imprimir Ficha
        </a>
        <a href="{{ route('pets.pdf', $pet) }}" class="btn btn-outline-danger btn-sm">
            <i class="fas fa-file-pdf mr-1"></i> Baixar PDF
        </a>
    </div>
</div>
<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-body text-center">
                @if($pet->photo_url)
                <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}" class="rounded-circle mx-auto mb-3" style="width: 128px; height: 128px; object-fit: cover;">
                @else
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 96px; height: 96px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white);">
                    <i class="fas fa-paw" style="font-size: 2.5rem; color: var(--brand-primary, #455e36);"></i>
                </div>
                @endif
                <h5 class="font-weight-bold">{{ $pet->name }}</h5>
                <p class="text-muted mb-2">
                    @php
                        $speciesLabels = config('species');
                    @endphp
                    {{ $speciesLabels[$pet->species] ?? $pet->species }} - {{ $pet->breedRelation?->name ?? $pet->breed ?? 'SRD' }}
                </p>

                @if(!$pet->is_active)
                <div class="alert alert-dark py-2 px-2 mb-2 text-left small shadow-sm">
                    <div class="font-weight-bold">
                        <i class="fas fa-ban mr-1"></i> FICHA COM BAIXA / INATIVA
                    </div>
                    @if($pet->inactivation_reason_label)
                        <div><strong>Motivo:</strong> {{ $pet->inactivation_reason_label }}</div>
                    @endif
                    @if($pet->inactivated_at)
                        <div><strong>Data da baixa:</strong> {{ $pet->inactivated_at->format('d/m/Y H:i') }}</div>
                    @endif
                    @if($pet->inactivation_notes)
                        <div class="mt-1">{{ $pet->inactivation_notes }}</div>
                    @endif
                    <div class="mt-1 text-warning">
                        <i class="fas fa-bell-slash mr-1"></i> Avisos futuros (vacinas, lembretes, aniversários) desativados.
                    </div>
                </div>
                @elseif($pet->notifications_disabled)
                <div class="alert alert-secondary py-1 px-2 mb-2 text-center small shadow-sm">
                    <i class="fas fa-bell-slash mr-1"></i> Notificações e avisos futuros desativados para este animal.
                </div>
                @endif

                @if($pet->is_aggressive)
                <div class="alert alert-danger py-1 px-2 mb-2 font-weight-bold text-center small shadow-sm">
                    <i class="fas fa-exclamation-triangle mr-1"></i> ANIMAL BRAVO / CUIDADO NO MANEJO
                </div>
                @endif

                <hr>

                <div class="text-left small">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Gênero:</span>
                        <span>{{ $pet->gender === 'male' ? 'Macho' : 'Fêmea' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Castrado:</span>
                        <span class="badge {{ $pet->is_neutered ? 'badge-success' : 'badge-secondary' }}">{{ $pet->is_neutered ? 'Sim' : 'Não' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Idade:</span>
                        <span>{{ $pet->age ?? '-' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Peso:</span>
                        <span>{{ $pet->weight !== null ? number_format((float) $pet->weight, 3, ',', '.') . ' kg' : '-' }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Porte:</span>
                        <span>{{ ucfirst($pet->size ?? '-') }}</span>
                    </div>
                    @if($pet->color)
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Pelagem/Cor:</span>
                        <span>{{ $pet->color }}</span>
                    </div>
                    @endif
                    @if($pet->microchip)
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Microchip:</span>
                        <span>{{ $pet->microchip }}</span>
                    </div>
                    @endif
                    @if($pet->microchip_date)
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Data Microchip:</span>
                        <span>{{ $pet->microchip_date->format('d/m/Y') }}</span>
                    </div>
                    @endif
                    @if($pet->rg_number)
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">RG Animal:</span>
                        <span>{{ $pet->rg_number }} @if($pet->rg_issuer)({{ $pet->rg_issuer }})@endif</span>
                    </div>
                    @endif

                    @if($pet->pathologies)
                    <div class="mt-2 p-2 bg-light rounded border-left border-danger">
                        <span class="font-weight-bold text-danger d-block"><i class="fas fa-notes-medical mr-1"></i> Patologias:</span>
                        <span class="text-dark">{{ $pet->pathologies }}</span>
                    </div>
                    @endif

                    @if($pet->surgical_history)
                    <div class="mt-2 p-2 bg-light rounded border-left border-primary">
                        <span class="font-weight-bold text-primary d-block"><i class="fas fa-syringe mr-1"></i> Cirurgias Prévias:</span>
                        <span class="text-dark">{{ $pet->surgical_history }}</span>
                    </div>
                    @endif

                    @if($pet->notes)
                    <div class="mt-2 p-2 bg-light rounded border-left border-secondary">
                        <span class="font-weight-bold text-muted d-block"><i class="fas fa-comment-alt mr-1"></i> Observações:</span>
                        <span class="text-dark">{!! nl2br(e($pet->notes)) !!}</span>
                    </div>
                    @endif
                </div>

                <hr>

                <button onclick="openEditModal({{ $pet->id }})" class="btn btn-primary btn-block">
                    <i class="fas fa-edit mr-1"></i> Editar
                </button>
                <a href="{{ route('pets.timeline', $pet) }}" class="btn btn-secondary-custom btn-block mt-2">
                    <i class="fas fa-history mr-1"></i> Timeline
                </a>
                <a href="{{ route('pets.print', $pet) }}" target="_blank" class="btn btn-outline-primary btn-block mt-2">
                    <i class="fas fa-print mr-1"></i> Imprimir Ficha
                </a>
                <a href="{{ route('pets.pdf', $pet) }}" class="btn btn-outline-danger btn-block mt-2">
                    <i class="fas fa-file-pdf mr-1"></i> Baixar PDF
                </a>

                <hr class="my-2">

                @if($pet->is_active)
                    <button type="button" class="btn btn-outline-dark btn-block btn-sm" data-toggle="modal" data-target="#deactivatePetModal">
                        <i class="fas fa-ban mr-1"></i> Dar Baixa / Inativar Ficha
                    </button>
                    <form action="{{ route('pets.toggle-notifications', $pet) }}" method="POST" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-block btn-sm">
                            @if($pet->notifications_disabled)
                                <i class="fas fa-bell mr-1"></i> Reativar Avisos Futuros
                            @else
                                <i class="fas fa-bell-slash mr-1"></i> Silenciar Avisos Futuros
                            @endif
                        </button>
                    </form>
                @else
                    <form action="{{ route('pets.reactivate', $pet) }}" method="POST" onsubmit="return confirm('Reativar a ficha deste animal e restaurar os avisos futuros?')">
                        @csrf
                        <button type="submit" class="btn btn-success btn-block btn-sm">
                            <i class="fas fa-undo mr-1"></i> Reativar Ficha
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-users mr-2"></i>Tutores</h5>
            </div>
            <div class="card-body p-0">
                @forelse($pet->tutors as $tutor)
                <a href="{{ route('tutors.show', $tutor) }}" class="text-decoration-none">
                    <div class="d-flex align-items-center p-3 border-bottom">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mr-3" style="width: 40px; height: 40px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white); color: var(--brand-primary, #455e36); font-weight: bold;">
                            {{ substr($tutor->name, 0, 1) }}
                        </div>
                        <div>
                            <div class="font-weight-bold text-dark">{{ $tutor->name }}</div>
                            <small class="text-muted">{{ $tutor->pivot->is_primary ? 'Titular' : 'Secundário' }}</small>
                        </div>
                    </div>
                </a>
                @empty
                <p class="text-muted text-center mb-0 py-3">Nenhum tutor vinculado.</p>
                @endforelse
            </div>
        </div>

        @php
            $petCurrentYearBdays = $pet->birthdayReminders->filter(function ($r) {
                $ref = $r->scheduled_date ?? $r->sent_at ?? $r->created_at;
                return $ref && (int) $ref->year === (int) now()->year;
            });
            $petFirstTutor = $pet->tutors->first();
        @endphp
        <div class="card mt-3" id="card-notificacao-aniversario">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-birthday-cake mr-2 text-danger"></i>Aniversário / Notificação</h5>
                @if($pet->birth_date)
                    <span class="badge badge-light border">{{ $pet->birth_date->format('d/m/Y') }}</span>
                @endif
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <small class="text-muted d-block mb-1">Situação no ano atual ({{ now()->year }}):</small>
                    @include('vaccination-center._contact_status_badge', [
                        'reminders' => $petCurrentYearBdays,
                    ])
                </div>

                @if($pet->is_active && !$pet->notifications_disabled)
                    <div class="mt-2">
                        <button type="button"
                                onclick="openManualNotifyModal('birthday', {{ $pet->id }}, {{ json_encode($pet->name . ' — Aniversário') }}, '')"
                                class="btn bg-teal text-white btn-sm btn-block">
                            <i class="fas fa-user-check mr-1"></i> Marcar como Notificado Manualmente
                        </button>
                        @if($petFirstTutor)
                            <button type="button"
                                    onclick="openBirthdayWhatsAppModal({{ $pet->id }}, {{ $petFirstTutor->id }})"
                                    class="btn btn-outline-success btn-sm btn-block mt-1">
                                <i class="fab fa-whatsapp mr-1"></i> Enviar Parabéns via WhatsApp
                            </button>
                        @endif
                    </div>
                @endif

                @if($pet->birthdayReminders->count() > 0)
                    <hr class="my-2">
                    <small class="text-muted font-weight-bold d-block mb-1">Histórico de Parabéns ({{ $pet->birthdayReminders->count() }})</small>
                    <div class="list-group list-group-flush small">
                        @foreach($pet->birthdayReminders->take(5) as $bRem)
                            <div class="list-group-item px-0 py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="badge badge-{{ $bRem->status_badge }}">{{ $bRem->status_label }}</span>
                                    <small class="text-muted">{{ ($bRem->sent_at ?? $bRem->created_at)?->format('d/m/Y H:i') }}</small>
                                </div>
                                <div class="text-muted mt-1">
                                    @if($bRem->destination)<strong>{{ $bRem->destination }}</strong> · @endif
                                    {{ $bRem->sentByUser?->name ?? 'Automático' }}
                                </div>
                                @if($bRem->message_body)
                                    <div class="text-dark mt-1">{{ $bRem->message_body }}</div>
                                @endif
                                @if($bRem->cancelled_reason)
                                    <div class="text-danger mt-1">Cancelado: {{ $bRem->cancelled_reason }}</div>
                                @endif
                                @if($bRem->is_manual_notification && $bRem->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED)
                                    <form action="{{ route('vaccination-center.manual-notify.undo', $bRem) }}" method="POST" class="mt-1">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-secondary" onclick="return confirm('Desfazer esta marcação manual? O histórico de auditoria será preservado.')">
                                            <i class="fas fa-undo mr-1"></i>Desfazer
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-md-8">
        {{-- BARRA DE AÇÕES RÁPIDAS CLÍNICAS --}}
        <div class="card mb-3 shadow-sm border-0 bg-light">
            <div class="card-body p-2 d-flex flex-wrap align-items-center">
                <span class="small font-weight-bold text-muted mr-2 mb-1"><i class="fas fa-bolt text-warning mr-1"></i> Ações Rápidas:</span>
                <a href="{{ route('medical-records.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-primary mr-1 mb-1">
                    <i class="fas fa-file-medical mr-1"></i> Atendimento
                </a>
                <a href="{{ route('vaccinations.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-success mr-1 mb-1">
                    <i class="fas fa-syringe mr-1"></i> Vacina / Preventivo
                </a>
                <a href="{{ route('prescriptions.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-warning text-dark mr-1 mb-1">
                    <i class="fas fa-prescription mr-1"></i> Receita
                </a>
                <a href="{{ route('laboratory-orders.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-secondary mr-1 mb-1">
                    <i class="fas fa-flask mr-1"></i> Pedido Exames
                </a>
                <a href="{{ route('imaging-exams.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-dark mr-1 mb-1">
                    <i class="fas fa-x-ray mr-1"></i> Exame Imagem
                </a>
                <a href="{{ route('consent-forms.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-outline-primary mr-1 mb-1">
                    <i class="fas fa-file-contract mr-1"></i> Emitir Termo
                </a>
                <a href="{{ route('health-certificates.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-outline-success mr-1 mb-1">
                    <i class="fas fa-plane mr-1"></i> Atestado Viagem
                </a>
                <a href="{{ route('appointments.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-xs btn-outline-info mr-1 mb-1">
                    <i class="fas fa-calendar-plus mr-1"></i> Agendar
                </a>
                @if($pet->is_active && !$pet->notifications_disabled)
                <button type="button" onclick="openManualNotifyModal('birthday', {{ $pet->id }}, {{ json_encode($pet->name . ' — Aniversário') }}, '')" class="btn btn-xs bg-teal text-white mr-1 mb-1">
                    <i class="fas fa-user-check mr-1"></i> Parabéns Manual
                </button>
                @endif
            </div>
        </div>

        <div class="card" id="card-atendimentos">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-file-medical mr-2"></i>Últimos Atendimentos</h5>
                <a href="{{ route('medical-records.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-sm btn-primary">
                    <i class="fas fa-plus mr-1"></i> Novo
                </a>
            </div>
            <div class="card-body p-0">
                @if($pet->medicalRecords->count() > 0)
                <div class="list-group list-group-flush">
                    @foreach($pet->medicalRecords->take(5) as $record)
                    <a href="{{ route('medical-records.show', $record) }}" class="list-group-item list-group-item-action d-flex align-items-center">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mr-3" style="width: 40px; height: 40px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white); color: var(--brand-primary, #455e36);">
                            <i class="fas fa-file-medical"></i>
                        </div>
                        <div class="flex-fill">
                            <div class="font-weight-bold">{{ $record->date->format('d/m/Y') }}</div>
                            <small class="text-muted">{{ Str::limit(strip_tags($record->diagnosis), 50) ?: 'Sem diagnóstico' }}</small>
                        </div>
                        <small class="text-muted">{{ $record->vet->name ?? '-' }}</small>
                    </a>
                    @endforeach
                </div>
                @else
                <p class="text-muted text-center mb-0 py-4">Nenhum atendimento registrado.</p>
                @endif
            </div>
        </div>

        <span id="card-parasitario"></span>
        <div class="card mt-3" id="card-vacinas">
            @php
                $allPreventives = $pet->vaccinations->sortByDesc(fn ($v) => $v->date ?? $v->scheduled_date ?? $v->created_at);
                $cntVac = $allPreventives->filter(fn ($v) => ($v->record_type ?? 'vaccine') === 'vaccine')->count();
                $cntDew = $allPreventives->filter(fn ($v) => ($v->record_type ?? 'vaccine') === 'dewormer')->count();
                $cntAnt = $allPreventives->filter(fn ($v) => ($v->record_type ?? 'vaccine') === 'antiparasitic')->count();
                $cntMed = $allPreventives->filter(fn ($v) => ($v->record_type ?? 'vaccine') === 'medication')->count();
                $cntSch = $allPreventives->filter(fn ($v) => ($v->status ?? 'applied') === 'scheduled')->count();
                $cntOvd = $allPreventives->filter(fn ($v) => $v->is_overdue)->count();
            @endphp
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h5 class="mb-0"><i class="fas fa-syringe mr-2"></i>Vacinas, Vermífugos e Antiparasitários</h5>
                <div class="d-flex flex-wrap align-items-center" style="gap: 4px;">
                    <a href="{{ route('pets.vaccinations.card.print', $pet) }}" target="_blank" class="btn btn-xs btn-outline-secondary" title="Carteira de Vacinação (somente vacinas)">
                        <i class="fas fa-id-card mr-1"></i> Carteira
                    </a>
                    <a href="{{ route('pets.preventive.print', $pet) }}" target="_blank" class="btn btn-xs btn-outline-info" title="Imprimir Histórico Preventivo Completo">
                        <i class="fas fa-print mr-1"></i> Histórico
                    </a>
                    <a href="{{ route('vaccinations.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus mr-1"></i> Novo Registro
                    </a>
                </div>
            </div>
            <div class="card-body p-0">
                @if($allPreventives->count() > 0)
                <div class="px-3 py-2 border-bottom bg-light d-flex flex-wrap align-items-center" style="gap: 4px;" id="petPreventiveFilters">
                    <button type="button" class="btn btn-xs btn-primary js-prev-filter active" data-filter="all">Todos ({{ $allPreventives->count() }})</button>
                    <button type="button" class="btn btn-xs btn-outline-primary js-prev-filter" data-filter="vaccine">Vacinas ({{ $cntVac }})</button>
                    <button type="button" class="btn btn-xs btn-outline-info js-prev-filter" data-filter="dewormer">Vermífugos ({{ $cntDew }})</button>
                    <button type="button" class="btn btn-xs btn-outline-warning js-prev-filter" data-filter="antiparasitic">Antiparasitários ({{ $cntAnt }})</button>
                    @if($cntMed > 0)
                        <button type="button" class="btn btn-xs btn-outline-secondary js-prev-filter" data-filter="medication">Medicamentos ({{ $cntMed }})</button>
                    @endif
                    @if($cntSch > 0)
                        <button type="button" class="btn btn-xs btn-outline-secondary js-prev-filter" data-filter="scheduled">Planejadas ({{ $cntSch }})</button>
                    @endif
                    @if($cntOvd > 0)
                        <button type="button" class="btn btn-xs btn-outline-danger js-prev-filter" data-filter="overdue">Atrasadas ({{ $cntOvd }})</button>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-sm mb-0" id="petPreventiveTable">
                        <thead>
                            <tr>
                                <th>Classificação</th>
                                <th>Produto / Vacina</th>
                                <th>Situação</th>
                                <th>Data / Prevista</th>
                                <th>Próxima Dose</th>
                                <th>Lote / Lab.</th>
                                <th style="width: 130px;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($allPreventives as $vaccination)
                            @php
                                $rType = $vaccination->record_type ?? 'vaccine';
                                $rStatus = $vaccination->status ?? 'applied';
                                $effectiveStatus = $vaccination->effective_manual_status;
                            @endphp
                            <tr data-record-type="{{ $rType }}" data-status="{{ $rStatus }}" data-overdue="{{ $vaccination->is_overdue ? '1' : '0' }}">
                                <td class="align-middle">
                                    <span class="badge badge-{{ $vaccination->record_type_badge }}">{{ $vaccination->record_type_label }}</span>
                                </td>
                                <td class="align-middle">
                                    <strong>{{ $vaccination->vaccine }}</strong>
                                    @if($vaccination->sequence_number && $vaccination->sequence_total)
                                        <span class="badge badge-light border ml-1">{{ $vaccination->sequence_number }}/{{ $vaccination->sequence_total }}</span>
                                    @endif
                                    @if($vaccination->active_ingredient)
                                        <br><small class="text-muted">{{ $vaccination->active_ingredient }}</small>
                                    @elseif($vaccination->dose)
                                        <br><small class="text-muted">{{ $vaccination->dose }}</small>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    <span class="badge badge-{{ $vaccination->status_badge }} mb-1 d-inline-block">{{ $vaccination->status_label }}</span>
                                    <form action="{{ route('vaccinations.update-status', $vaccination) }}" method="POST" class="mt-1">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="return_to" value="pet">
                                        <select name="manual_status" class="form-control form-control-sm py-0 px-1" style="height: 24px; font-size: 11px; min-width: 96px;" onchange="this.form.submit()" aria-label="Alterar situação">
                                            @foreach(\App\Models\Vaccination::MANUAL_STATUS_OPTIONS as $stKey => $stLabel)
                                                <option value="{{ $stKey }}" {{ $effectiveStatus === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td class="align-middle" data-order="{{ ($vaccination->date ?? $vaccination->scheduled_date)?->format('Y-m-d') ?? '' }}">
                                    @if($vaccination->date)
                                        {{ $vaccination->date->format('d/m/Y') }}
                                    @elseif($vaccination->scheduled_date)
                                        <span class="text-info">Prev.: {{ $vaccination->scheduled_date->format('d/m/Y') }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="align-middle" data-order="{{ $vaccination->next_date ? $vaccination->next_date->format('Y-m-d') : '' }}">
                                    @if($vaccination->next_date)
                                        <span class="{{ $vaccination->is_overdue ? 'font-weight-bold text-danger' : '' }}">
                                            {{ $vaccination->next_date->format('d/m/Y') }}
                                        </span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="align-middle">
                                    {{ $vaccination->batch ?? $vaccination->lot ?? '-' }}
                                    @if($vaccination->laboratory)<br><small class="text-muted">{{ $vaccination->laboratory }}</small>@endif
                                </td>
                                <td class="align-middle text-nowrap">
                                    <a href="{{ route('vaccinations.show', $vaccination) }}?return_to=pet" class="btn btn-action btn-info" title="Detalhes / Gerenciar"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('vaccinations.edit', $vaccination) }}?return_to=pet" class="btn btn-action btn-primary" title="Editar"><i class="fas fa-edit"></i></a>
                                    <form action="{{ route('vaccinations.destroy', $vaccination) }}" method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja excluir este registro de {{ addslashes($vaccination->vaccine) }}? Esta ação não pode ser desfeita.')">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="return_to" value="pet">
                                        <button type="submit" class="btn btn-action btn-danger" title="Excluir"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-muted text-center mb-0 py-4">Nenhuma vacina, vermífugo ou antiparasitário registrado.</p>
                @endif
            </div>
        </div>

        @include('pets.partials._exam_results_section')

        {{-- Certificados Sanitários / Atestados de Viagem --}}
        @can('certificado-sanitario')
        <div class="card card-outline card-teal" id="card-certificados">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <h3 class="card-title">
                    <i class="fas fa-passport mr-1 text-teal"></i> Certificados Sanitários ({{ $pet->healthCertificates->count() }})
                </h3>
                <div class="card-tools">
                    <a href="{{ route('health-certificates.create', ['pet_id' => $pet->id, 'return_to' => 'pet']) }}" class="btn btn-primary btn-xs">
                        <i class="fas fa-plus mr-1"></i> Emitir Novo Certificado
                    </a>
                </div>
            </div>
            <div class="card-body">
                @if($pet->healthCertificates->count() > 0)
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Nº Certificado</th>
                                    <th>Tipo</th>
                                    <th>Destino</th>
                                    <th>Emissão</th>
                                    <th>Validade</th>
                                    <th>Veterinário(a)</th>
                                    <th>Situação</th>
                                    <th style="width: 170px;">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pet->healthCertificates as $cert)
                                <tr>
                                    <td><strong>{{ $cert->certificate_number }}</strong></td>
                                    <td>{{ $cert->type_label }}</td>
                                    <td>{{ $cert->formatted_destination }}</td>
                                    <td>{{ $cert->issue_date ? $cert->issue_date->format('d/m/Y') : '-' }}</td>
                                    <td>{{ $cert->expiration_date ? $cert->expiration_date->format('d/m/Y') : 'Indeterminada' }}</td>
                                    <td>
                                        {{ $cert->issuerVet?->name ?? '-' }}
                                        @if($cert->issuerVet?->formatted_crmv)
                                            <br><small class="text-muted">{{ $cert->issuerVet->formatted_crmv }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge badge-{{ $cert->status_badge }}">{{ $cert->status_label }}</span>
                                    </td>
                                    <td>
                                        <a href="{{ route('health-certificates.show', $cert) }}" class="btn btn-xs btn-info" title="Visualizar">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="{{ route('health-certificates.print', [$cert, 'return_to' => 'pet']) }}" target="_blank" class="btn btn-xs btn-secondary" title="Imprimir">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <a href="{{ route('health-certificates.pdf', $cert) }}" class="btn btn-xs btn-success" title="Baixar PDF">
                                            <i class="fas fa-file-pdf"></i>
                                        </a>
                                        <a href="{{ route('health-certificates.edit', [$cert, 'return_to' => 'pet']) }}" class="btn btn-xs btn-primary" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-muted text-center mb-0">
                        Nenhum certificado sanitário / atestado de viagem emitido para este animal.
                    </p>
                @endif
            </div>
        </div>
        @endcan
    </div>
</div>
@include('pets.partials._exam_result_modals')
@endsection

@push('modals')
<div class="modal fade" id="petModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="petModalTitle">Editar Pet</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('pet-form', key('pet-form-show'))
            </div>
        </div>
    </div>
</div>

@if($pet->is_active)
<div class="modal fade" id="deactivatePetModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="{{ route('pets.deactivate', $pet) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-ban mr-1"></i> Dar Baixa / Inativar Ficha — {{ $pet->name }}</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    Ao dar baixa na ficha do animal, todo o histórico clínico é preservado, mas a ficha fica marcada como <strong>inativa</strong> e os avisos futuros (vacinas, vermífugos, antiparasitários, aniversários e lembretes) deixam de ser enviados.
                </p>

                <div class="form-group">
                    <label for="inactivation_reason">Motivo da Baixa *</label>
                    <select name="inactivation_reason" id="inactivation_reason" class="form-control" required onchange="toggleDeathFields(this.value)">
                        @foreach(\App\Models\Pet::INACTIVATION_REASONS as $rKey => $rLabel)
                            <option value="{{ $rKey }}" {{ $rKey === 'falecimento' ? 'selected' : '' }}>{{ $rLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="deathExtraFields">
                    <div class="form-row">
                        <div class="form-group col-md-5">
                            <label for="death_date">Data do Óbito</label>
                            <input type="date" name="death_date" id="death_date" class="form-control" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="form-group col-md-7">
                            <label for="death_cause">Causa (opcional)</label>
                            <input type="text" name="death_cause" id="death_cause" class="form-control" placeholder="Ex: Causas naturais / Patologia">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="inactivation_notes">Observações (opcional)</label>
                    <textarea name="inactivation_notes" id="inactivation_notes" rows="2" class="form-control" placeholder="Informações adicionais sobre a baixa..."></textarea>
                </div>

                <div class="custom-control custom-checkbox">
                    <input type="hidden" name="disable_notifications" value="0">
                    <input type="checkbox" name="disable_notifications" value="1" class="custom-control-input" id="disable_notifications" checked>
                    <label class="custom-control-label small font-weight-bold" for="disable_notifications">
                        Desativar todos os avisos e lembretes futuros deste animal (vacinas, vermífugos, aniversários e banho/tosa)
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fas fa-ban mr-1"></i> Confirmar Baixa na Ficha
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@include('vaccination-center._modals')
@endpush

@push('scripts')
<script>
function toggleDeathFields(reason) {
    var el = document.getElementById('deathExtraFields');
    if (el) {
        el.style.display = (reason === 'falecimento') ? '' : 'none';
    }
}
document.addEventListener('livewire:initialized', function() {
    Livewire.on('close-modal', function() { $('#petModal').modal('hide'); });
    Livewire.on('pet-saved', function() { location.reload(); });
});
function openEditModal(id) {
    Livewire.dispatch('editPet', { id: id });
    document.getElementById('petModalTitle').textContent = 'Editar Pet';
    $('#petModal').modal('show');
}
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-prev-filter');
    if (!btn) return;
    const filter = btn.dataset.filter;
    document.querySelectorAll('#petPreventiveFilters .js-prev-filter').forEach(b => {
        b.classList.remove('active', 'btn-primary');
        if (!b.className.includes('btn-outline-')) b.classList.add('btn-outline-secondary');
    });
    btn.classList.add('active', 'btn-primary');
    btn.classList.remove('btn-outline-primary', 'btn-outline-info', 'btn-outline-warning', 'btn-outline-secondary', 'btn-outline-danger');

    document.querySelectorAll('#petPreventiveTable tbody tr').forEach(tr => {
        let show = true;
        if (filter === 'vaccine' || filter === 'dewormer' || filter === 'antiparasitic' || filter === 'medication') {
            show = tr.dataset.recordType === filter;
        } else if (filter === 'scheduled') {
            show = tr.dataset.status === 'scheduled';
        } else if (filter === 'overdue') {
            show = tr.dataset.overdue === '1';
        }
        tr.style.display = show ? '' : 'none';
    });
});
</script>
@endpush
