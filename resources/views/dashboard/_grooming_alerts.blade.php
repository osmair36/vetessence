@if(\Illuminate\Support\Facades\Gate::any(['atendimentos', 'lembrete-vacinas', 'pet-shop-subscriptions.view']))
@php
    $ga = $groomingAlerts ?? [
        'today' => collect(),
        'tomorrow' => collect(),
        'upcoming' => collect(),
        'unscheduled_packages' => collect(),
        'counts' => [
            'today_total' => 0, 'today_pending' => 0, 'today_in_progress' => 0,
            'today_ready' => 0, 'today_delivered' => 0, 'today_late' => 0,
            'today_active' => 0, 'today_not_notified' => 0,
            'tomorrow_total' => 0, 'upcoming_total' => 0, 'unscheduled_packages' => 0,
        ],
    ];
    $gc = $ga['counts'];
    $gToday = $ga['today'];
    $gUpcoming = $ga['upcoming'];
    $gUnscheduled = $ga['unscheduled_packages'];
    $nowHm = now()->format('H:i');
    $soonHm = now()->addMinutes(60)->format('H:i');

    $gStatusMap = [
        'scheduled'   => ['label' => 'Agendado',       'badge' => 'primary', 'next' => 'checked_in',  'next_label' => 'Chegou'],
        'confirmed'   => ['label' => 'Confirmado',     'badge' => 'primary', 'next' => 'checked_in',  'next_label' => 'Chegou'],
        'checked_in'  => ['label' => 'Chegou',         'badge' => 'info',    'next' => 'in_progress', 'next_label' => 'Iniciar'],
        'in_progress' => ['label' => 'Em Atendimento', 'badge' => 'warning', 'next' => 'completed',   'next_label' => 'Pronto'],
        'completed'   => ['label' => 'Pronto',         'badge' => 'success', 'next' => 'delivered',   'next_label' => 'Entregar'],
        'delivered'   => ['label' => 'Entregue',       'badge' => 'secondary','next' => null,         'next_label' => null],
    ];
@endphp

<div class="card card-outline card-teal mb-4 shadow-sm" id="painel-banho-tosa">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
        <h3 class="card-title mb-0">
            <i class="fas fa-bell text-warning mr-2"></i>
            <i class="fas fa-bath text-teal mr-1"></i>
            <strong>Lembretes e Notificações — Banho &amp; Tosa e Pacotes</strong>
            @if($gc['today_active'] > 0)
                <span class="badge badge-danger ml-2">{{ $gc['today_active'] }} ativo(s) hoje</span>
            @endif
            @if($gc['today_late'] > 0)
                <span class="badge badge-warning ml-1"><i class="fas fa-clock mr-1"></i>{{ $gc['today_late'] }} aguardando chegada</span>
            @endif
            @if($gc['unscheduled_packages'] > 0)
                <span class="badge badge-purple ml-1">{{ $gc['unscheduled_packages'] }} pacote(s) sem horário</span>
            @endif
        </h3>
        <div class="card-tools d-flex flex-wrap align-items-center" style="gap: 4px;">
            @can('atendimentos')
            <a href="{{ route('grooming-board.index') }}" class="btn btn-xs btn-info">
                <i class="fas fa-columns mr-1"></i> Quadro Banho &amp; Tosa
            </a>
            <a href="{{ route('appointments.create', ['type' => 'grooming']) }}" class="btn btn-xs btn-primary">
                <i class="fas fa-plus mr-1"></i> Agendar Banho
            </a>
            @endcan
            @can('pet-shop-subscriptions.view')
            <a href="{{ route('pet-shop-subscriptions.index') }}" class="btn btn-xs btn-outline-secondary">
                <i class="fas fa-box-open mr-1"></i> Pacotes
            </a>
            @endcan
            @can('lembrete-vacinas')
            <a href="{{ route('vaccination-center.index', ['tab' => 'banho_tosa']) }}" class="btn btn-xs btn-success">
                <i class="fab fa-whatsapp mr-1"></i> Central WhatsApp
            </a>
            @endcan
        </div>
    </div>

    <div class="card-body">
        {{-- Resumo rapido para a equipe --}}
        <div class="row mb-3">
            <div class="col-md-3 col-6 mb-2 mb-md-0">
                <div class="border rounded p-2 d-flex align-items-center bg-light">
                    <span class="badge badge-teal p-2 mr-2" style="background:#20c997;color:#fff;"><i class="fas fa-bath fa-lg"></i></span>
                    <div>
                        <div class="small text-muted">Banhos Hoje</div>
                        <div class="font-weight-bold h5 mb-0">
                            {{ $gc['today_total'] }}
                            @if($gc['today_ready'] > 0)
                                <small class="text-success font-weight-normal">({{ $gc['today_ready'] }} pronto)</small>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-2 mb-md-0">
                <div class="border rounded p-2 d-flex align-items-center bg-light">
                    <span class="badge badge-info p-2 mr-2"><i class="fas fa-calendar-day fa-lg"></i></span>
                    <div>
                        <div class="small text-muted">Previstos Amanhã</div>
                        <div class="font-weight-bold h5 mb-0">{{ $gc['tomorrow_total'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="border rounded p-2 d-flex align-items-center bg-light">
                    <span class="badge badge-success p-2 mr-2"><i class="fab fa-whatsapp fa-lg"></i></span>
                    <div>
                        <div class="small text-muted">Sem Aviso WhatsApp Hoje</div>
                        <div class="font-weight-bold h5 mb-0 {{ $gc['today_not_notified'] > 0 ? 'text-warning' : 'text-success' }}">
                            {{ $gc['today_not_notified'] }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="border rounded p-2 d-flex align-items-center bg-light">
                    <span class="badge badge-warning p-2 mr-2"><i class="fas fa-box-open fa-lg"></i></span>
                    <div>
                        <div class="small text-muted">Pacotes Sem Horário</div>
                        <div class="font-weight-bold h5 mb-0 {{ $gc['unscheduled_packages'] > 0 ? 'text-danger' : 'text-success' }}">
                            {{ $gc['unscheduled_packages'] }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Abas de acompanhamento da equipe --}}
        <ul class="nav nav-tabs mb-3" id="groomingAlertTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <a class="nav-link active" id="tab-groom-today" data-toggle="tab" href="#pane-groom-today" role="tab" aria-controls="pane-groom-today" aria-selected="true">
                    <i class="fas fa-clock mr-1" aria-hidden="true"></i> Hoje ({{ now()->format('d/m') }})
                    <span class="badge badge-{{ $gc['today_active'] > 0 ? 'danger' : 'secondary' }} ml-1">{{ $gc['today_total'] }}</span>
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link" id="tab-groom-upcoming" data-toggle="tab" href="#pane-groom-upcoming" role="tab" aria-controls="pane-groom-upcoming" aria-selected="false">
                    <i class="fas fa-calendar-week mr-1" aria-hidden="true"></i> Amanhã e Próx. 7 Dias
                    <span class="badge badge-info ml-1">{{ $gc['upcoming_total'] }}</span>
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link" id="tab-groom-packages" data-toggle="tab" href="#pane-groom-packages" role="tab" aria-controls="pane-groom-packages" aria-selected="false">
                    <i class="fas fa-box-open mr-1" aria-hidden="true"></i> Pacotes Sem Horário
                    <span class="badge badge-{{ $gc['unscheduled_packages'] > 0 ? 'warning' : 'secondary' }} ml-1">{{ $gc['unscheduled_packages'] }}</span>
                </a>
            </li>
        </ul>

        <div class="tab-content">
            {{-- ABA 1: HOJE --}}
            <div class="tab-pane fade show active" id="pane-groom-today" role="tabpanel">
                @if($gToday->count() > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 110px;">Horário</th>
                                <th>Pet / Pacote</th>
                                <th>Tutor / Telefone</th>
                                <th>Serviço / Banhista</th>
                                <th style="width: 130px;">Status</th>
                                <th style="width: 120px;">WhatsApp</th>
                                <th style="width: 185px;">Ações Rápidas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($gToday as $appt)
                            @php
                                $tutor = $appt->pet?->tutors?->first();
                                $hora = $appt->time instanceof \Carbon\Carbon ? $appt->time->format('H:i') : ($appt->time ? substr((string) $appt->time, 0, 5) : '--:--');
                                $st = $gStatusMap[$appt->status] ?? ['label' => $appt->status, 'badge' => 'secondary', 'next' => null, 'next_label' => null];
                                $isLate = in_array($appt->status, ['scheduled', 'confirmed'], true) && $hora !== '--:--' && $hora < $nowHm;
                                $isSoon = in_array($appt->status, ['scheduled', 'confirmed'], true) && $hora !== '--:--' && $hora >= $nowHm && $hora <= $soonHm;
                                $sub = $appt->relationLoaded('petShopSubscription') ? $appt->petShopSubscription : null;
                                $svcNames = $appt->services->map(fn($s) => $s->service?->name)->filter()->implode(', ') ?: ($appt->reason ?: 'Banho e Tosa');
                                $lastRem = $appt->reminders->first();
                                $waSent = $appt->reminders->first(fn($r) => in_array($r->status, ['sent_to_api', 'sent', 'delivered', 'read'], true));
                            @endphp
                            <tr class="{{ $isLate ? 'table-danger' : ($isSoon ? 'table-warning' : '') }}">
                                <td class="align-middle">
                                    <strong class="h6 mb-0">{{ $hora }}</strong>
                                    @if($isLate)
                                        <br><span class="badge badge-danger"><i class="fas fa-exclamation-circle mr-1"></i>Atrasado</span>
                                    @elseif($isSoon)
                                        <br><span class="badge badge-warning"><i class="fas fa-bell mr-1"></i>Em breve</span>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    @if($appt->pet)
                                        <a href="{{ route('pets.show', $appt->pet) }}" class="font-weight-bold">{{ $appt->pet->name }}</a>
                                    @else - @endif
                                    @if($sub && $sub->package)
                                        <br>
                                        <a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="badge badge-purple" title="Abrir assinatura do pacote">
                                            <i class="fas fa-box-open mr-1"></i>{{ $sub->package->name }}
                                            @if($appt->package_session_number && $sub->total_uses)
                                                ({{ $appt->package_session_number }}/{{ $sub->total_uses }})
                                            @endif
                                        </a>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    @if($tutor)
                                        <a href="{{ route('tutors.show', $tutor) }}">{{ $tutor->name }}</a>
                                        <br><small class="text-muted"><i class="fas fa-phone-alt mr-1"></i>{{ $tutor->phone ?: 'Sem telefone' }}</small>
                                    @else
                                        <span class="text-danger small">Sem tutor</span>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    <span class="small">{{ $svcNames }}</span>
                                    @if($appt->groomer)
                                        <br><small class="text-muted"><i class="fas fa-user-tag mr-1"></i>{{ $appt->groomer->name }}</small>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    <span class="badge badge-{{ $st['badge'] }}">{{ $st['label'] }}</span>
                                </td>
                                <td class="align-middle">
                                    @include('vaccination-center._contact_status_badge', [
                                        'reminders' => $appt->reminders,
                                    ])
                                </td>
                                <td class="align-middle text-nowrap">
                                    @if($tutor)
                                        <button type="button" onclick="openGroomingWhatsAppModal({{ $appt->id }}, {{ $tutor->id }})" class="btn btn-xs btn-success" title="Enviar Lembrete via WhatsApp">
                                            <i class="fab fa-whatsapp"></i> Avisar
                                        </button>
                                    @endif
                                    <button type="button" onclick="openManualNotifyModal('appointment', {{ $appt->id }}, '{{ addslashes(($appt->pet?->name ?? 'Pet') . ' — Banho & Tosa ' . $hora) }}', '')" class="btn btn-xs bg-teal text-white" title="Marcar como Notificado Manualmente">
                                        <i class="fas fa-user-check"></i> Manual
                                    </button>
                                    @if($st['next'] && \Illuminate\Support\Facades\Gate::allows('atendimentos'))
                                        <button type="button" class="btn btn-xs btn-outline-primary js-dash-groom-status" data-id="{{ $appt->id }}" data-status="{{ $st['next'] }}" title="Avançar para {{ $st['next_label'] }}">
                                            <i class="fas fa-arrow-right mr-1"></i>{{ $st['next_label'] }}
                                        </button>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-muted text-center py-3 mb-0">
                    <i class="fas fa-check-circle text-success mr-1"></i> Nenhum banho ou tosa agendado para hoje ({{ now()->format('d/m/Y') }}).
                </p>
                @endif
            </div>

            {{-- ABA 2: AMANHÃ E PRÓXIMOS 7 DIAS --}}
            <div class="tab-pane fade" id="pane-groom-upcoming" role="tabpanel">
                @if($gUpcoming->count() > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 135px;">Data / Horário</th>
                                <th>Pet / Pacote</th>
                                <th>Tutor / Telefone</th>
                                <th>Serviço / Banhista</th>
                                <th style="width: 115px;">WhatsApp</th>
                                <th style="width: 110px;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($gUpcoming as $appt)
                            @php
                                $tutor = $appt->pet?->tutors?->first();
                                $hora = $appt->time instanceof \Carbon\Carbon ? $appt->time->format('H:i') : ($appt->time ? substr((string) $appt->time, 0, 5) : '--:--');
                                $isTomorrow = $appt->date && $appt->date->isTomorrow();
                                $sub = $appt->relationLoaded('petShopSubscription') ? $appt->petShopSubscription : null;
                                $svcNames = $appt->services->map(fn($s) => $s->service?->name)->filter()->implode(', ') ?: ($appt->reason ?: 'Banho e Tosa');
                                $waSent = $appt->reminders->first(fn($r) => in_array($r->status, ['sent_to_api', 'sent', 'delivered', 'read'], true));
                            @endphp
                            <tr class="{{ $isTomorrow ? 'table-info' : '' }}">
                                <td class="align-middle">
                                    <strong>{{ $appt->date?->format('d/m/Y') }}</strong> às <strong>{{ $hora }}</strong>
                                    @if($isTomorrow)
                                        <br><span class="badge badge-warning">Amanhã</span>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    @if($appt->pet)
                                        <a href="{{ route('pets.show', $appt->pet) }}" class="font-weight-bold">{{ $appt->pet->name }}</a>
                                    @else - @endif
                                    @if($sub && $sub->package)
                                        <br>
                                        <a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="badge badge-purple">
                                            <i class="fas fa-box-open mr-1"></i>{{ $sub->package->name }}
                                            @if($appt->package_session_number && $sub->total_uses)
                                                ({{ $appt->package_session_number }}/{{ $sub->total_uses }})
                                            @endif
                                        </a>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    @if($tutor)
                                        <a href="{{ route('tutors.show', $tutor) }}">{{ $tutor->name }}</a>
                                        <br><small class="text-muted">{{ $tutor->phone ?: 'Sem telefone' }}</small>
                                    @else
                                        <span class="text-danger small">Sem tutor</span>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    <span class="small">{{ $svcNames }}</span>
                                    @if($appt->groomer)
                                        <br><small class="text-muted">{{ $appt->groomer->name }}</small>
                                    @endif
                                </td>
                                <td class="align-middle">
                                    @if($waSent)
                                        <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Avisado</span>
                                    @else
                                        <span class="badge badge-light border text-muted">Aguardando</span>
                                    @endif
                                </td>
                                <td class="align-middle text-nowrap">
                                    @if($tutor)
                                        <button type="button" onclick="openGroomingWhatsAppModal({{ $appt->id }}, {{ $tutor->id }})" class="btn btn-xs btn-success" title="Antecipar Lembrete WhatsApp">
                                            <i class="fab fa-whatsapp"></i> Avisar
                                        </button>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-muted text-center py-3 mb-0">Nenhum agendamento de Banho e Tosa previsto para os próximos 7 dias.</p>
                @endif
            </div>

            {{-- ABA 3: PACOTES ATIVOS SEM PRÓXIMO HORÁRIO AGENDADO --}}
            <div class="tab-pane fade" id="pane-groom-packages" role="tabpanel">
                @if($gUnscheduled->count() > 0)
                <div class="alert alert-warning py-2 px-3 small mb-2">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    Os pacotes abaixo estão <strong>ativos com sessões restantes</strong>, mas ainda <strong>não possuem próximo horário de banho agendado</strong>. Agende os horários para que a equipe e o WhatsApp avisem o tutor automaticamente.
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Pet</th>
                                <th>Tutor / Telefone</th>
                                <th>Pacote</th>
                                <th>Sessões Restantes</th>
                                <th>Validade</th>
                                <th style="width: 150px;">Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($gUnscheduled as $sub)
                            @php $tutor = $sub->pet?->tutors?->first(); @endphp
                            <tr>
                                <td class="align-middle">
                                    @if($sub->pet)
                                        <a href="{{ route('pets.show', $sub->pet) }}" class="font-weight-bold">{{ $sub->pet->name }}</a>
                                    @else - @endif
                                </td>
                                <td class="align-middle">
                                    @if($tutor)
                                        <a href="{{ route('tutors.show', $tutor) }}">{{ $tutor->name }}</a>
                                        <br><small class="text-muted">{{ $tutor->phone ?: 'Sem telefone' }}</small>
                                    @else
                                        <span class="text-muted small">Sem tutor</span>
                                    @endif
                                </td>
                                <td class="align-middle"><strong>{{ $sub->package?->name ?? 'Pacote' }}</strong></td>
                                <td class="align-middle">
                                    <span class="badge badge-info">{{ $sub->remaining_uses }}/{{ $sub->total_uses }}</span>
                                </td>
                                <td class="align-middle">
                                    {{ $sub->end_date ? $sub->end_date->format('d/m/Y') : 'Indeterminado' }}
                                </td>
                                <td class="align-middle">
                                    <a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="btn btn-xs btn-primary">
                                        <i class="fas fa-calendar-plus mr-1"></i> Agendar Horários
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-muted text-center py-3 mb-0">
                    <i class="fas fa-check-circle text-success mr-1"></i> Todos os pacotes ativos de Banho &amp; Tosa já estão com seus horários agendados!
                </p>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.js-dash-groom-status');
    if (!btn) return;
    const id = btn.dataset.id;
    const status = btn.dataset.status;
    btn.disabled = true;
    fetch('/grooming-board/' + id + '/status', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify({ status: status })
    })
    .then(r => r.json())
    .then(d => {
        if (d && d.success) {
            location.reload();
        } else {
            btn.disabled = false;
        }
    })
    .catch(() => { btn.disabled = false; });
});
</script>
@endpush
@endif
