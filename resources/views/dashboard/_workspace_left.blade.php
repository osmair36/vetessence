@php
    $canGrooming = \Illuminate\Support\Facades\Gate::any(['atendimentos', 'lembrete-vacinas', 'pet-shop-subscriptions.view']);
    $canVac = \Illuminate\Support\Facades\Gate::allows('lembrete-vacinas');

    $gCounts = $groomingAlerts['counts'] ?? null;
    $groomToday = collect($groomingAlerts['today'] ?? []);
    $groomUpcoming = collect($groomingAlerts['upcoming'] ?? []);
    $unscheduledPackages = collect($groomingAlerts['unscheduled_packages'] ?? []);
    $hasUrgentGrooming = is_array($gCounts) && (
        ($gCounts['today_late'] ?? 0) > 0
        || ($gCounts['today_not_notified'] ?? 0) > 0
        || ($gCounts['today_total'] ?? 0) > 0
        || ($gCounts['unscheduled_packages'] ?? 0) > 0
    );

    $vacTodayCount = isset($vaccineStats['due_today']) ? (int) $vaccineStats['due_today'] : null;
    $vacOverdueCount = isset($vaccineStats['overdue']) ? (int) $vaccineStats['overdue'] : 0;
    $todayVacList = isset($todayVaccinations) ? collect($todayVaccinations) : null;

    $statusLabels = [
        'scheduled' => ['Agendado', 'blue'],
        'confirmed' => ['Confirmado', 'green'],
        'waiting' => ['Aguardando', 'yellow'],
        'in_progress' => ['Em andamento', 'peach'],
        'ready' => ['Pronto', 'lilac'],
        'delivered' => ['Entregue', 'green'],
    ];
    $nextStatusMap = [
        'scheduled' => ['in_progress', 'Iniciar'],
        'confirmed' => ['in_progress', 'Iniciar'],
        'waiting' => ['in_progress', 'Iniciar'],
        'in_progress' => ['ready', 'Pronto'],
        'ready' => ['delivered', 'Entregar'],
    ];
    $monthsPtShort = [1=>'jan.',2=>'fev.',3=>'mar.',4=>'abr.',5=>'mai.',6=>'jun.',7=>'jul.',8=>'ago.',9=>'set.',10=>'out.',11=>'nov.',12=>'dez.'];
@endphp

<section class="p" id="painel-banho-tosa" aria-label="Lembretes e Notificações — Banho &amp; Tosa e Pacotes">
    <h2 class="sr-only">Lembretes e Notificações — Banho &amp; Tosa e Pacotes</h2>
    @if($hasUrgentGrooming)
        <span class="sr-only">Lembrete de Banho &amp; Tosa / Pacotes</span>
    @endif

    <div class="dm-tabs" role="tablist" aria-label="Painel operacional esquerdo">
        <button type="button"
                class="btn dark js-dm-tab ab-interactive-3d ab-dashboard-card"
                role="tab"
                id="dmTabBanho"
                aria-selected="true"
                aria-controls="dmPaneBanho"
                data-tab-group="left"
                data-tab-target="dmPaneBanho">
            Banho e tosa
            @if(is_array($gCounts) && ($gCounts['today_total'] ?? 0) > 0)
                · {{ number_format((int) $gCounts['today_total'], 0, ',', '.') }}
            @endif
        </button>
        <button type="button"
                class="btn green js-dm-tab ab-interactive-3d ab-dashboard-card"
                role="tab"
                id="dmTabVacinas"
                aria-selected="false"
                aria-controls="dmPaneVacinas"
                data-tab-group="left"
                data-tab-target="dmPaneVacinas">
            Vacinações · {{ $vacTodayCount !== null ? number_format($vacTodayCount, 0, ',', '.') . ' hoje' : '—' }}
            @if($vacOverdueCount > 0)
                <span class="dm-tab-alert-tag" title="Vacinas e preventivos em atraso">{{ number_format($vacOverdueCount, 0, ',', '.') }} atraso</span>
            @endif
        </button>
    </div>

    {{-- ABA 1: BANHO E TOSA --}}
    <div class="dm-pane is-active" id="dmPaneBanho" role="tabpanel" aria-labelledby="dmTabBanho" data-pane-group="left">
        @if(!$canGrooming)
            <div class="dm-empty" role="status">
                <b class="dm-empty-title">Acesso restrito</b>
                <small>Seu perfil não possui permissão para visualizar o painel de Banho e Tosa.</small>
            </div>
        @elseif(!is_array($gCounts))
            <div class="dm-empty" role="alert">
                <b class="dm-empty-title">Não foi possível carregar Banho e Tosa</b>
                <small>Ocorreu um erro ao consultar os dados de agendamentos e pacotes.</small>
            </div>
        @else
            <div class="r dm-bath-actions">
                @can('atendimentos')
                <a href="{{ route('grooming-board.index') }}" class="btn blue ab-interactive-3d ab-dashboard-card">Quadro de horários</a>
                <a href="{{ route('appointments.create', ['type' => 'grooming']) }}" class="btn dark ab-interactive-3d ab-dashboard-card">+ Agendar banho</a>
                @endcan
                @can('pet-shop-subscriptions.view')
                <a href="{{ route('pet-shop-subscriptions.index') }}" class="btn lilac ab-interactive-3d ab-dashboard-card">Pacotes</a>
                @endcan
                @can('lembrete-vacinas')
                <a href="{{ route('vaccination-center.index', ['tab' => 'banho_tosa']) }}" class="btn green ab-interactive-3d ab-dashboard-card">Central WhatsApp</a>
                @endcan
            </div>

            <div class="g dm-bath-kpis">
                <button type="button" class="tile green js-dm-subtab-jump ab-interactive-3d ab-dashboard-card" data-subtab-target="dmSubGroomToday">
                    <b class="dm-sub-label">Banhos hoje</b>
                    <b class="dm-sub-val">{{ number_format((int) ($gCounts['today_total'] ?? 0), 0, ',', '.') }}</b>
                </button>
                <button type="button" class="tile blue js-dm-subtab-jump ab-interactive-3d ab-dashboard-card" data-subtab-target="dmSubGroomUpcoming">
                    <b class="dm-sub-label">Previstos amanhã</b>
                    <b class="dm-sub-val">{{ number_format((int) ($gCounts['tomorrow_total'] ?? 0), 0, ',', '.') }}</b>
                </button>
                <button type="button" class="tile yellow js-dm-subtab-jump ab-interactive-3d ab-dashboard-card" data-subtab-target="dmSubGroomToday">
                    <b class="dm-sub-label">Sem aviso hoje</b>
                    <b class="dm-sub-val">{{ number_format((int) ($gCounts['today_not_notified'] ?? 0), 0, ',', '.') }}</b>
                </button>
                <button type="button" class="tile peach js-dm-subtab-jump ab-interactive-3d ab-dashboard-card" data-subtab-target="dmSubGroomPackages" aria-label="Pacotes Sem Horário">
                    <b class="dm-sub-label">Pacotes sem horário<span class="sr-only"> Pacotes Sem Horário</span></b>
                    <b class="dm-sub-val">{{ number_format((int) ($gCounts['unscheduled_packages'] ?? 0), 0, ',', '.') }}</b>
                </button>
            </div>

            <div class="dm-subtabs" role="tablist" aria-label="Listas de Banho e Tosa">
                <button type="button" class="btn green is-sub-active js-dm-subtab ab-interactive-3d ab-dashboard-card" role="tab" aria-selected="true" data-subtab-target="dmSubGroomToday">
                    Hoje · {{ number_format((int) ($gCounts['today_total'] ?? 0), 0, ',', '.') }}
                </button>
                <button type="button" class="btn yellow js-dm-subtab ab-interactive-3d ab-dashboard-card" role="tab" aria-selected="false" data-subtab-target="dmSubGroomUpcoming">
                    Amanhã e 7 dias · {{ number_format((int) ($gCounts['upcoming_total'] ?? 0), 0, ',', '.') }}
                </button>
                <button type="button" class="btn peach js-dm-subtab ab-interactive-3d ab-dashboard-card" role="tab" aria-selected="false" data-subtab-target="dmSubGroomPackages">
                    Pacotes sem horário · {{ number_format((int) ($gCounts['unscheduled_packages'] ?? 0), 0, ',', '.') }}
                </button>
            </div>

            {{-- Sub-aba: Hoje --}}
            <div class="dm-subpane is-active" id="dmSubGroomToday" role="tabpanel">
                @if($groomToday->count() > 0)
                @php
                    $nowHm = now()->format('H:i');
                    $soonHm = now()->addMinutes(60)->format('H:i');
                @endphp
                <div class="dm-scroll-area">
                    <table class="dm-table">
                        <thead>
                            <tr>
                                <th>Horário</th>
                                <th>Pet / Tutor</th>
                                <th>Serviço / Pacote</th>
                                <th>Status</th>
                                <th>Aviso</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groomToday as $appt)
                            @php
                                $pet = $appt->pet;
                                $tutor = $pet?->tutors?->first();
                                $hora = $appt->time instanceof \Carbon\Carbon
                                    ? $appt->time->format('H:i')
                                    : ($appt->time ? substr((string) $appt->time, 0, 5) : '--:--');
                                $st = $statusLabels[$appt->status] ?? [ucfirst((string) $appt->status), 'blue'];
                                $nextSt = $nextStatusMap[$appt->status] ?? null;
                                $isLate = in_array($appt->status, ['scheduled', 'confirmed'], true) && $hora !== '--:--' && $hora < $nowHm;
                                $isSoon = in_array($appt->status, ['scheduled', 'confirmed'], true) && $hora !== '--:--' && $hora >= $nowHm && $hora <= $soonHm;
                                $sub = $appt->relationLoaded('petShopSubscription') ? $appt->petShopSubscription : null;
                                $svcNames = $appt->services->map(fn($s) => $s->service?->name)->filter()->implode(', ') ?: ($appt->reason ?: 'Banho e Tosa');
                                $activeRems = $appt->reminders->filter(fn($r) => $r->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED);
                                $latestRealNotif = $activeRems
                                    ->filter(fn($r) => $r->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED || $r->is_whatsapp_sent)
                                    ->sortByDesc(fn($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)
                                    ->first();
                            @endphp
                            <tr>
                                <td>
                                    <b>{{ $hora }}</b>
                                    @if($isLate)
                                        <br><span class="dm-tag rose">Atrasado</span>
                                    @elseif($isSoon)
                                        <br><span class="dm-tag yellow">Em breve</span>
                                    @endif
                                </td>
                                <td>
                                    @if($pet)
                                        <a href="{{ route('pets.show', $pet) }}" class="dm-inline-link">{{ $pet->name }}</a>
                                    @else
                                        <b>-</b>
                                    @endif
                                    <br>
                                    @if($tutor)
                                        <small><a href="{{ route('tutors.show', $tutor) }}" style="color:#4F5E56">{{ $tutor->name }}</a> @if($tutor->phone) · {{ $tutor->phone }} @endif</small>
                                    @else
                                        <small>Sem tutor</small>
                                    @endif
                                </td>
                                <td>
                                    <span>{{ $svcNames }}</span>
                                    @if($sub && $sub->package)
                                        <br>
                                        <a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="dm-tag lilac" title="Abrir assinatura do pacote">
                                            {{ $sub->package->name }}
                                            @if($appt->package_session_number && $sub->total_uses)
                                                ({{ $appt->package_session_number }}/{{ $sub->total_uses }})
                                            @endif
                                        </a>
                                    @endif
                                </td>
                                <td><span class="dm-tag {{ $st[1] }}">{{ $st[0] }}</span></td>
                                <td>
                                    @if($latestRealNotif && $latestRealNotif->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED)
                                        <span class="dm-tag blue" title="{{ $latestRealNotif->message_body }}">{{ $latestRealNotif->manual_summary }}</span>
                                        <form action="{{ route('vaccination-center.manual-notify.undo', $latestRealNotif) }}" method="POST" style="display:inline;margin-left:4px">
                                            @csrf
                                            <button type="submit" style="border:0;background:transparent;padding:0;font-size:11px;color:#4F5E56;cursor:pointer;text-decoration:underline" title="Desfazer marcação manual (preserva histórico)" onclick="return confirm('Desfazer esta marcação manual? O registro permanecerá salvo no histórico de auditoria.')">desfazer</button>
                                        </form>
                                    @elseif($latestRealNotif && $latestRealNotif->is_whatsapp_sent)
                                        <span class="dm-tag green" title="WhatsApp enviado">WhatsApp — {{ ($latestRealNotif->sent_at ?? $latestRealNotif->created_at)?->format('d/m/Y \à\s H:i') }}</span>
                                    @else
                                        <span class="dm-tag yellow">Sem aviso</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="r" style="gap:4px">
                                        @if($tutor && $canVac)
                                        <button type="button" class="btn green dm-btn-compact" onclick="openGroomingWhatsAppModal({{ $appt->id }}, {{ $tutor->id }})">WhatsApp</button>
                                        @endif
                                        @if($canVac)
                                        <button type="button" class="btn blue dm-btn-compact" title="Marcar como notificado manualmente"
                                                onclick="openManualNotifyModal('appointment', {{ $appt->id }}, {{ json_encode(($pet->name ?? 'Pet') . ' — Banho & Tosa ' . $hora) }}, '')">Manual</button>
                                        @endif
                                        @if($nextSt && \Illuminate\Support\Facades\Gate::allows('atendimentos'))
                                        <button type="button" class="btn peach dm-btn-compact js-dash-groom-status" data-id="{{ $appt->id }}" data-status="{{ $nextSt[0] }}">{{ $nextSt[1] }}</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="dm-empty">
                    <b class="dm-empty-title">A agenda está tranquila por aqui</b>
                    <small>Nenhum banho ou tosa agendado para hoje.</small>
                    @can('atendimentos')
                    <a href="{{ route('appointments.create', ['type' => 'grooming']) }}" class="btn green ab-interactive-3d ab-dashboard-card">Agendar agora →</a>
                    @endcan
                </div>
                @endif
            </div>

            {{-- Sub-aba: Amanhã e 7 dias --}}
            <div class="dm-subpane" id="dmSubGroomUpcoming" role="tabpanel">
                @if($groomUpcoming->count() > 0)
                <div class="dm-scroll-area">
                    <table class="dm-table">
                        <thead>
                            <tr>
                                <th>Data / Hora</th>
                                <th>Pet / Tutor</th>
                                <th>Serviço / Pacote</th>
                                <th>Aviso</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groomUpcoming as $appt)
                            @php
                                $pet = $appt->pet;
                                $tutor = $pet?->tutors?->first();
                                $hora = $appt->time instanceof \Carbon\Carbon
                                    ? $appt->time->format('H:i')
                                    : ($appt->time ? substr((string) $appt->time, 0, 5) : '--:--');
                                $isTomorrow = $appt->date && $appt->date->isTomorrow();
                                $sub = $appt->relationLoaded('petShopSubscription') ? $appt->petShopSubscription : null;
                                $svcNames = $appt->services->map(fn($s) => $s->service?->name)->filter()->implode(', ') ?: ($appt->reason ?: 'Banho e Tosa');
                                $activeUpRems = $appt->reminders->filter(fn($r) => $r->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED);
                                $latestUpReal = $activeUpRems
                                    ->filter(fn($r) => $r->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED || $r->is_whatsapp_sent)
                                    ->sortByDesc(fn($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)
                                    ->first();
                            @endphp
                            <tr>
                                <td>
                                    <b>{{ $appt->date?->format('d/m/Y') ?? '-' }}</b>
                                    @if($isTomorrow)
                                        <span class="dm-tag blue">Amanhã</span>
                                    @endif
                                    <br><small>{{ $hora }}</small>
                                </td>
                                <td>
                                    @if($pet)
                                        <a href="{{ route('pets.show', $pet) }}" class="dm-inline-link">{{ $pet->name }}</a>
                                    @else
                                        <b>-</b>
                                    @endif
                                    <br>
                                    @if($tutor)
                                        <small><a href="{{ route('tutors.show', $tutor) }}" style="color:#4F5E56">{{ $tutor->name }}</a> @if($tutor->phone) · {{ $tutor->phone }} @endif</small>
                                    @endif
                                </td>
                                <td>
                                    <span>{{ $svcNames }}</span>
                                    @if($sub && $sub->package)
                                        <br><a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="dm-tag lilac">{{ $sub->package->name }}</a>
                                    @endif
                                </td>
                                <td>
                                    @if($latestUpReal && $latestUpReal->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED)
                                        <span class="dm-tag blue" title="{{ $latestUpReal->message_body }}">{{ $latestUpReal->manual_summary }}</span>
                                        <form action="{{ route('vaccination-center.manual-notify.undo', $latestUpReal) }}" method="POST" style="display:inline;margin-left:4px">
                                            @csrf
                                            <button type="submit" style="border:0;background:transparent;padding:0;font-size:11px;color:#4F5E56;cursor:pointer;text-decoration:underline" title="Desfazer marcação manual (preserva histórico)" onclick="return confirm('Desfazer esta marcação manual? O registro permanecerá salvo no histórico de auditoria.')">desfazer</button>
                                        </form>
                                    @elseif($latestUpReal && $latestUpReal->is_whatsapp_sent)
                                        <span class="dm-tag green">WhatsApp — {{ ($latestUpReal->sent_at ?? $latestUpReal->created_at)?->format('d/m/Y \à\s H:i') }}</span>
                                    @else
                                        <span class="dm-tag yellow">Aguardando</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="r" style="gap:4px">
                                        @if($tutor && $canVac)
                                        <button type="button" class="btn green dm-btn-compact" onclick="openGroomingWhatsAppModal({{ $appt->id }}, {{ $tutor->id }})">WhatsApp</button>
                                        @endif
                                        @if($canVac)
                                        <button type="button" class="btn blue dm-btn-compact" title="Marcar como notificado manualmente"
                                                onclick="openManualNotifyModal('appointment', {{ $appt->id }}, {{ json_encode(($pet->name ?? 'Pet') . ' — Banho & Tosa (' . ($appt->date?->format('d/m/Y') ?? '') . ' ' . $hora . ')') }}, '')">Manual</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="dm-empty">
                    <b class="dm-empty-title">A agenda está tranquila por aqui</b>
                    <small>Nenhum banho ou tosa agendado para amanhã e próximos 7 dias.</small>
                    @can('atendimentos')
                    <a href="{{ route('appointments.create', ['type' => 'grooming']) }}" class="btn green ab-interactive-3d ab-dashboard-card">Agendar agora →</a>
                    @endcan
                </div>
                @endif
            </div>

            {{-- Sub-aba: Pacotes sem horário --}}
            <div class="dm-subpane" id="dmSubGroomPackages" role="tabpanel">
                @if($unscheduledPackages->count() > 0)
                <div class="dm-scroll-area">
                    <table class="dm-table">
                        <thead>
                            <tr>
                                <th>Pet / Tutor</th>
                                <th>Pacote</th>
                                <th>Sessões</th>
                                <th>Validade</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($unscheduledPackages as $sub)
                            @php
                                $subTutor = $sub->pet?->tutors?->first();
                            @endphp
                            <tr>
                                <td>
                                    @if($sub->pet)
                                        <a href="{{ route('pets.show', $sub->pet) }}" class="dm-inline-link">{{ $sub->pet->name }}</a>
                                    @else
                                        <b>-</b>
                                    @endif
                                    <br><small>{{ $subTutor->name ?? 'Sem tutor' }}</small>
                                </td>
                                <td><b>{{ $sub->package?->name ?? 'Pacote Pet Shop' }}</b></td>
                                <td>
                                    <span class="dm-tag peach">{{ $sub->remaining_uses }}/{{ $sub->total_uses }}</span>
                                </td>
                                <td>{{ $sub->end_date ? $sub->end_date->format('d/m/Y') : 'Indeterminado' }}</td>
                                <td>
                                    <div class="r" style="gap:4px">
                                        @can('pet-shop-subscriptions.view')
                                        <a href="{{ route('pet-shop-subscriptions.show', $sub) }}" class="btn lilac dm-btn-compact">Agendar horários</a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="dm-empty">
                    <b class="dm-empty-title">Todos os pacotes estão em dia</b>
                    <small>Todos os pacotes ativos de Banho &amp; Tosa já estão com seus horários agendados.</small>
                </div>
                @endif
            </div>
        @endif
    </div>

    {{-- ABA 2: VACINAÇÕES --}}
    <div class="dm-pane" id="dmPaneVacinas" role="tabpanel" aria-labelledby="dmTabVacinas" data-pane-group="left">
        @if(!$canVac)
            <div class="dm-empty" role="status">
                <b class="dm-empty-title">Acesso restrito</b>
                <small>Seu perfil não possui permissão para visualizar os lembretes de vacinação.</small>
            </div>
        @elseif($todayVacList === null)
            <div class="dm-empty" role="alert">
                <b class="dm-empty-title">Erro ao carregar vacinações</b>
                <small>Não foi possível consultar a lista de vacinações de hoje.</small>
            </div>
        @else
            <div class="r j" style="flex-shrink:0">
                <div class="r">
                    <input type="search"
                           id="dmVacSearch"
                           class="dm-search-input"
                           aria-label="Pesquisar pet ou tutor"
                           placeholder="Pesquisar pet ou tutor…">
                    <select id="dmVacPerPage" class="dm-per-page" aria-label="Quantidade de registros por página">
                        <option value="2" selected>2 por pág.</option>
                        <option value="5">5 por pág.</option>
                        <option value="10">10 por pág.</option>
                        <option value="all">Todos</option>
                    </select>
                </div>
                <a href="{{ route('vaccination-center.index', ['tab' => 'vacinas', 'bucket' => 'today']) }}" class="btn green">Ver todos →</a>
            </div>

            @if($todayVacList->count() > 0)
            <div class="dm-scroll-area">
                <table class="dm-table" id="dashboardVacTable">
                    <thead>
                        <tr>
                            <th class="is-sortable" data-vac-sort="pet" tabindex="0">Pet / Tutor</th>
                            <th class="is-sortable" data-vac-sort="vaccine" tabindex="0">Vacina / Laboratório</th>
                            <th class="is-sortable" data-vac-sort="date" tabindex="0">Última / Próxima</th>
                            <th class="is-sortable" data-vac-sort="status" tabindex="0">Situação</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody id="dmVacTbody">
                        @foreach($todayVacList as $vac)
                        @php
                            $tutor = $vac->pet?->tutors?->first();
                            $lastReminder = $vac->reminders->first();
                            $effDate = $vac->effective_due_date;
                            $lastDateFmt = (!$vac->is_scheduled && $vac->date)
                                ? $vac->date->format('d') . ' ' . ($monthsPtShort[(int) $vac->date->format('n')] ?? '') . ' ' . $vac->date->format('Y')
                                : 'Agendada';
                            $nextDateFmt = $effDate
                                ? $effDate->format('d') . ' ' . ($monthsPtShort[(int) $effDate->format('n')] ?? '') . ' ' . $effDate->format('Y')
                                : '-';
                            $sortDateKey = $effDate ? $effDate->format('Y-m-d') : '9999-99-99';
                            $searchHaystack = mb_strtolower(trim(($vac->pet->name ?? '') . ' ' . ($tutor->name ?? '') . ' ' . ($tutor->phone ?? '') . ' ' . ($vac->vaccine ?? '') . ' ' . ($vac->laboratory ?? '')));
                            $metaParts = array_filter([
                                $vac->laboratory ?: null,
                                ($vac->record_type && $vac->record_type !== 'vaccine') ? ($vac->record_type_label ?? null) : null,
                                $vac->sequence_number ? ('Dose ' . $vac->sequence_number . ($vac->sequence_total ? '/' . $vac->sequence_total : '')) : null,
                                $vac->is_external ? 'Fez em casa' : null,
                            ]);
                        @endphp
                        <tr data-vac-row="1"
                            data-search="{{ $searchHaystack }}"
                            data-pet="{{ mb_strtolower($vac->pet->name ?? '') }}"
                            data-vaccine="{{ mb_strtolower($vac->vaccine ?? '') }}"
                            data-date="{{ $sortDateKey }}"
                            data-status="{{ mb_strtolower($vac->classification_label ?? '') }}">
                            <td>
                                @if($vac->pet)
                                    <a href="{{ route('pets.show', $vac->pet) }}" class="dm-inline-link">{{ $vac->pet->name }}</a>
                                @else
                                    <b>-</b>
                                @endif
                                <br>
                                <span>{{ $tutor->name ?? 'Sem tutor' }}</span>
                                <br>
                                <small>{{ $tutor?->phone ?: 'Sem telefone' }}</small>
                            </td>
                            <td>
                                <b>{{ $vac->vaccine }}</b>
                                @if(count($metaParts) > 0)
                                    <br><small>{{ implode(' · ', $metaParts) }}</small>
                                @endif
                            </td>
                            <td>
                                <small>{{ $lastDateFmt }}</small>
                                <br><b>{{ $nextDateFmt }}</b>
                            </td>
                            <td>
                                <b>{{ $vac->classification_label ?? 'Vence hoje' }}</b>
                                @if($vac->last_contact_at)
                                    <br><span class="dm-tag blue">Manual {{ $vac->last_contact_at->format('d/m') }}</span>
                                @elseif($lastReminder && $lastReminder->status === 'sent')
                                    <br><span class="dm-tag green">WhatsApp</span>
                                @endif
                            </td>
                            <td>
                                <div class="r" style="gap:4px;flex-wrap:nowrap">
                                    @if($vac->pet_id)
                                    <a href="{{ route('vaccinations.index', ['pet_id' => $vac->pet_id]) }}" class="btn blue dm-btn-compact">Histórico</a>
                                    @endif
                                    <button type="button"
                                            class="btn green dm-btn-compact"
                                            onclick="openWhatsAppPreviewModal({{ $vac->id }}, {{ $tutor?->id ?? 'null' }})"
                                            {{ !$tutor ? 'disabled' : '' }}>
                                        WhatsApp
                                    </button>
                                    <div class="dm-more-wrap">
                                        <button type="button"
                                                class="btn lilac dm-btn-compact js-dm-more-trigger"
                                                aria-label="Mais ações para {{ $vac->pet->name ?? 'registro' }}"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                                data-menu-id="dmVacMenu-{{ $vac->id }}">•••</button>
                                        <div class="dm-more-menu" id="dmVacMenu-{{ $vac->id }}" role="menu">
                                            @if($vac->pet)
                                            <a href="{{ route('pets.show', $vac->pet) }}" class="dm-more-item" role="menuitem">Ficha do pet</a>
                                            @endif
                                            @if($tutor)
                                            <a href="{{ route('tutors.show', $tutor) }}" class="dm-more-item" role="menuitem">Ficha do tutor</a>
                                            @endif
                                            <button type="button" class="dm-more-item" role="menuitem"
                                                    onclick="openManualNotifyModal('vaccination', {{ $vac->id }}, {{ json_encode(($vac->pet->name ?? 'Pet') . ' — ' . $vac->vaccine) }}, {{ json_encode($vac->last_contact_notes ?? '') }})">
                                                Marcar notificado manual
                                            </button>
                                            <a href="{{ $vac->is_scheduled ? route('vaccinations.show', $vac) : route('vaccinations.create', ['pet_id' => $vac->pet_id, 'complete_vaccination_id' => $vac->id]) }}"
                                               class="dm-more-item" role="menuitem">
                                                {{ $vac->is_scheduled ? 'Confirmar aplicação' : 'Registrar aplicação' }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="dm-table-footer">
                <small id="dmVacCounter">Mostrando {{ $todayVacList->count() }} de {{ $todayVacList->count() }} registro(s)</small>
                <div class="r" style="gap:4px">
                    <button type="button" class="btn green dm-pager-btn" id="dmVacPrev" aria-label="Página anterior">‹</button>
                    <small id="dmVacPageInfo">1/1</small>
                    <button type="button" class="btn green dm-pager-btn" id="dmVacNext" aria-label="Próxima página">›</button>
                </div>
            </div>
            @else
            <div class="dm-empty">
                <b class="dm-empty-title">Nenhuma vacinação vencendo hoje</b>
                <small>Todos os protocolos com vencimento hoje já foram atendidos ou não há registros pendentes.</small>
                <a href="{{ route('vaccination-center.index', ['tab' => 'vacinas']) }}" class="btn green">Abrir central de vacinas →</a>
            </div>
            @endif
        @endif
    </div>
</section>
