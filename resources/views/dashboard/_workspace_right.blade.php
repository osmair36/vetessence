@php
    $canVac = \Illuminate\Support\Facades\Gate::allows('lembrete-vacinas');
    $hasStats = isset($vaccineStats) && is_array($vaccineStats);
    $waFailed = $hasStats ? (int) ($vaccineStats['messages_failed'] ?? 0) : 0;
    $bdayTodayCount = $hasStats ? (int) ($vaccineStats['birthdays_today'] ?? 0) : null;
    $bdayList = isset($todayBirthdays) ? collect($todayBirthdays) : null;

    $prevCards = $hasStats ? [
        ['Vacinas hoje', (int) ($vaccineStats['due_today'] ?? 0), 'peach', route('vaccination-center.index', ['tab' => 'vacinas', 'bucket' => 'today'])],
        ['Em atraso', (int) ($vaccineStats['overdue'] ?? 0), 'rose', route('vaccination-center.index', ['tab' => 'vacinas', 'bucket' => 'overdue'])],
        ['Próximos 7 dias', (int) ($vaccineStats['next_7_days'] ?? 0), 'blue', route('vaccination-center.index', ['tab' => 'vacinas', 'bucket' => 'next_7'])],
        ['Próximos 30 dias', (int) ($vaccineStats['next_30_days'] ?? 0), 'green', route('vaccination-center.index', ['tab' => 'vacinas', 'bucket' => 'next_30'])],
        ['Aniversários hoje', (int) ($vaccineStats['birthdays_today'] ?? 0), 'lilac', route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'today'])],
        ['Aniversários no mês', (int) ($vaccineStats['birthdays_month'] ?? 0), 'lilac', route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'month'])],
        ['Banho e tosa hoje', (int) ($vaccineStats['grooming_today'] ?? 0), 'yellow', route('vaccination-center.index', ['tab' => 'banho_tosa', 'groom_bucket' => 'today'])],
        ['Banho e tosa 7 dias', (int) ($vaccineStats['grooming_next_7_days'] ?? 0), 'blue', route('vaccination-center.index', ['tab' => 'banho_tosa', 'groom_bucket' => 'next_7'])],
    ] : [];
@endphp

<section class="p" id="painel-prevencao" aria-label="Prevenção, WhatsApp e Aniversariantes">
    <div class="dm-tabs" role="tablist" aria-label="Painel de prevenção e comunicação">
        <button type="button"
                class="btn dark js-dm-tab ab-interactive-3d ab-dashboard-card"
                role="tab"
                id="dmTabPrevencao"
                aria-selected="true"
                aria-controls="dmPanePrevencao"
                data-tab-group="right"
                data-tab-target="dmPanePrevencao">
            Prevenção
        </button>
        <button type="button"
                class="btn green js-dm-tab ab-interactive-3d ab-dashboard-card"
                role="tab"
                id="dmTabWhatsApp"
                aria-selected="false"
                aria-controls="dmPaneWhatsApp"
                data-tab-group="right"
                data-tab-target="dmPaneWhatsApp">
            WhatsApp
            @if($waFailed > 0)
                <span class="dm-tab-alert-tag" title="Falhas de envio no WhatsApp">{{ number_format($waFailed, 0, ',', '.') }} falhas</span>
            @endif
        </button>
        <button type="button"
                class="btn green js-dm-tab ab-interactive-3d ab-dashboard-card"
                role="tab"
                id="dmTabAniversariantes"
                aria-selected="false"
                aria-controls="dmPaneAniversariantes"
                data-tab-group="right"
                data-tab-target="dmPaneAniversariantes">
            Aniversariantes · {{ $bdayTodayCount !== null ? number_format($bdayTodayCount, 0, ',', '.') : '—' }}
        </button>
    </div>

    {{-- ABA 1: PREVENÇÃO --}}
    <div class="dm-pane is-active" id="dmPanePrevencao" role="tabpanel" aria-labelledby="dmTabPrevencao" data-pane-group="right">
        @if(!$canVac)
            <div class="dm-empty" role="status">
                <b class="dm-empty-title">Acesso restrito</b>
                <small>Seu perfil não possui permissão para visualizar indicadores de prevenção.</small>
            </div>
        @elseif(!$hasStats)
            <div class="dm-empty" role="alert">
                <b class="dm-empty-title">Erro ao carregar indicadores</b>
                <small>Não foi possível obter os dados de prevenção no momento.</small>
            </div>
        @else
            <div class="g dm-prev-grid">
                @foreach($prevCards as [$label, $value, $color, $url])
                <a href="{{ $url }}" class="tile {{ $color }} ab-interactive-3d ab-dashboard-card">
                    <b class="dm-prev-label">{{ $label }}</b>
                    <b class="dm-prev-val">{{ number_format($value, 0, ',', '.') }}</b>
                </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ABA 2: WHATSAPP --}}
    <div class="dm-pane" id="dmPaneWhatsApp" role="tabpanel" aria-labelledby="dmTabWhatsApp" data-pane-group="right">
        @if(!$canVac)
            <div class="dm-empty" role="status">
                <b class="dm-empty-title">Acesso restrito</b>
                <small>Seu perfil não possui permissão para visualizar a Central WhatsApp.</small>
            </div>
        @elseif(!$hasStats)
            <div class="dm-empty" role="alert">
                <b class="dm-empty-title">Erro ao carregar status do WhatsApp</b>
                <small>Não foi possível obter o resumo de envios.</small>
            </div>
        @else
            <div class="g dm-wa-grid">
                <a href="{{ route('vaccination-center.index', ['tab' => 'mensagens', 'msg_status' => 'sent']) }}" class="tile green ab-interactive-3d ab-dashboard-card">
                    <b>Enviados</b>
                    <b>{{ number_format((int) ($vaccineStats['messages_sent'] ?? 0), 0, ',', '.') }}</b>
                </a>
                <a href="{{ route('vaccination-center.index', ['tab' => 'mensagens', 'msg_status' => 'pending']) }}" class="tile yellow ab-interactive-3d ab-dashboard-card">
                    <b>Aguardando</b>
                    <b>{{ number_format((int) ($vaccineStats['messages_pending'] ?? 0), 0, ',', '.') }}</b>
                </a>
                <a href="{{ route('vaccination-center.index', ['tab' => 'mensagens', 'msg_status' => 'failed']) }}" class="tile rose ab-interactive-3d ab-dashboard-card">
                    <b>Falhas de envio</b>
                    <b>{{ number_format($waFailed, 0, ',', '.') }}</b>
                </a>
                <a href="{{ route('vaccination-center.index', ['tab' => 'configuracoes']) }}" class="tile lilac ab-interactive-3d ab-dashboard-card">
                    <b>Envio automático</b>
                    <span>{{ !empty($vaccineStats['auto_send_enabled']) ? 'Ativo' : 'Desativado' }}</span>
                </a>
                <a href="{{ route('vaccination-center.index') }}" class="tile blue ab-interactive-3d ab-dashboard-card">
                    <b>Abrir central</b>
                    <b aria-hidden="true">→</b>
                </a>
            </div>
        @endif
    </div>

    {{-- ABA 3: ANIVERSARIANTES --}}
    <div class="dm-pane" id="dmPaneAniversariantes" role="tabpanel" aria-labelledby="dmTabAniversariantes" data-pane-group="right">
        @if(!$canVac)
            <div class="dm-empty" role="status">
                <b class="dm-empty-title">Acesso restrito</b>
                <small>Seu perfil não possui permissão para visualizar aniversariantes.</small>
            </div>
        @elseif($bdayList === null)
            <div class="dm-empty" role="alert">
                <b class="dm-empty-title">Erro ao carregar aniversariantes</b>
                <small>Não foi possível consultar os aniversariantes de hoje.</small>
            </div>
        @elseif($bdayList->count() > 0)
            <div class="r j" style="flex-shrink:0">
                <input type="search"
                       id="dmBdaySearch"
                       class="dm-search-input"
                       style="max-width:none;min-width:0;flex:1"
                       aria-label="Pesquisar pet ou tutor aniversariante"
                       placeholder="Pesquisar aniversariante…">
                <div class="r" style="gap:4px;flex-shrink:0">
                    <button type="button" class="btn green dm-pager-btn" id="dmBdayPrev" aria-label="Aniversariantes anteriores">‹</button>
                    <small id="dmBdayPageInfo">1/1</small>
                    <button type="button" class="btn green dm-pager-btn" id="dmBdayNext" aria-label="Próximos aniversariantes">›</button>
                </div>
            </div>

            <div class="dm-bday-list" id="dmBdayList">
                @foreach($bdayList as $idx => $pet)
                @php
                    $tutor = $pet->tutors?->first();
                    $years = $pet->birth_date ? (int) $pet->birth_date->diffInYears(today()) : null;
                    $ageLabel = ($years !== null && $years > 0)
                        ? ($years . ' ' . ($years === 1 ? 'ano' : 'anos'))
                        : 'hoje';
                    $rowColor = $idx % 2 === 0 ? 'peach' : 'lilac';
                    $bdaySearch = mb_strtolower(trim(($pet->name ?? '') . ' ' . ($tutor->name ?? '') . ' ' . ($tutor->phone ?? '')));
                    $activeBdayRems = $pet->relationLoaded('birthdayReminders')
                        ? $pet->birthdayReminders->filter(fn($r) => $r->status !== \App\Models\VaccinationReminder::STATUS_CANCELLED)
                        : collect();
                    $latestBdayReal = $activeBdayRems
                        ->filter(fn($r) => $r->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED || $r->is_whatsapp_sent)
                        ->sortByDesc(fn($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)
                        ->first();
                @endphp
                <div class="dm-bday-item {{ $rowColor }}" data-bday-row="1" data-search="{{ $bdaySearch }}">
                    <div class="dm-bday-info">
                        <div class="dm-bday-name">
                            <a href="{{ route('pets.show', $pet) }}" class="dm-inline-link" style="color:#1F3029">{{ $pet->name }}</a>
                            <span>· {{ $ageLabel }}</span>
                        </div>
                        <div class="dm-bday-tutor">
                            {{ $tutor->name ?? 'Sem tutor' }} @if($tutor?->phone) · {{ $tutor->phone }} @endif
                        </div>
                        @if($latestBdayReal && $latestBdayReal->status === \App\Models\VaccinationReminder::STATUS_MANUAL_NOTIFIED)
                            <div class="dm-bday-status" style="margin-top:3px;display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                                <span class="dm-tag blue" style="font-size:11px;padding:1px 7px" title="{{ $latestBdayReal->message_body }}">
                                    <i class="fas fa-user-check" aria-hidden="true"></i> {{ $latestBdayReal->manual_summary }}
                                </span>
                                <form action="{{ route('vaccination-center.manual-notify.undo', $latestBdayReal) }}" method="POST" style="display:inline;margin:0">
                                    @csrf
                                    <button type="submit" style="border:0;background:transparent;padding:0;font-size:11px;color:#4F5E56;cursor:pointer;text-decoration:underline" title="Desfazer marcação manual (preserva histórico)" onclick="return confirm('Desfazer esta marcação manual? O registro permanecerá salvo no histórico de auditoria.')">desfazer</button>
                                </form>
                            </div>
                        @elseif($latestBdayReal && $latestBdayReal->is_whatsapp_sent)
                            <div class="dm-bday-status" style="margin-top:3px">
                                <span class="dm-tag green" style="font-size:11px;padding:1px 7px">
                                    <i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp — {{ ($latestBdayReal->sent_at ?? $latestBdayReal->created_at)?->format('d/m/Y \à\s H:i') }}
                                </span>
                            </div>
                        @endif
                    </div>
                    <div class="r" style="gap:4px;flex-shrink:0">
                        <button type="button"
                                class="btn green dm-btn-compact"
                                onclick="openBirthdayWhatsAppModal({{ $pet->id }}, {{ $tutor?->id ?? 'null' }})"
                                {{ !$tutor ? 'disabled' : '' }}>
                            WhatsApp
                        </button>
                        <button type="button"
                                class="btn blue dm-btn-compact"
                                title="Marcar como notificado manualmente"
                                aria-label="Marcar como notificado manualmente para {{ $pet->name }}"
                                onclick="openManualNotifyModal('birthday', {{ $pet->id }}, {{ json_encode($pet->name . ' — Aniversário') }}, '')">
                            <i class="fas fa-user-check" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                @endforeach
            </div>

            <a href="{{ route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'today']) }}" class="tile green dm-bday-footer ab-interactive-3d ab-dashboard-card">
                <b>Ver todos</b>
                <b aria-hidden="true">→</b>
            </a>
        @else
            <div class="dm-empty">
                <b class="dm-empty-title">Nenhum aniversariante hoje</b>
                <small>Não há pets cadastrados fazendo aniversário nesta data.</small>
            </div>
            <a href="{{ route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'month']) }}" class="tile green dm-bday-footer ab-interactive-3d ab-dashboard-card">
                <b>Ver aniversariantes do mês</b>
                <b aria-hidden="true">→</b>
            </a>
        @endif
    </div>
</section>
