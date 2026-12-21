@extends('layouts.adminlte', ['title' => $tutor->name])

@php
    $hasStatementFilter = !empty(array_filter($filters ?? [], fn ($v) => $v !== null && $v !== '' && $v !== 'all'));
    $activeTab = request('tab', $hasStatementFilter ? 'extrato' : 'resumo');
    $accountBalance = $statement['account']['balance'] ?? 0;
    $statusBadgeMap = [
        'ativo_recorrente' => 'badge-success',
        'ativo' => 'badge-primary',
        'em_risco' => 'badge-warning',
        'inativo' => 'badge-secondary',
        'sem_compras' => 'badge-light border',
    ];
@endphp

@section('content')
<div class="mb-3 d-flex flex-wrap justify-content-between align-items-center" style="gap:8px;">
    <a href="{{ route('tutors.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i> Voltar para lista
    </a>
    <div class="d-flex flex-wrap" style="gap:6px;">
        @can('tutor-account.view')
        <a href="{{ route('tutors.statement', $tutor) }}" class="btn btn-outline-success btn-sm">
            <i class="fas fa-wallet mr-1"></i> Extrato Completo
        </a>
        @endcan
        @if(Route::has('tutors.communication'))
        <a href="{{ route('tutors.communication', $tutor) }}" class="btn btn-outline-info btn-sm">
            <i class="fas fa-bell mr-1"></i> Notificações
        </a>
        @endif
        <a href="{{ route('tutors.print', $tutor) }}" target="_blank" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-print mr-1"></i> Imprimir Ficha
        </a>
        <a href="{{ route('tutors.pdf', $tutor) }}" class="btn btn-outline-danger btn-sm">
            <i class="fas fa-file-pdf mr-1"></i> Baixar PDF
        </a>
    </div>
</div>

<div class="row">
    {{-- Coluna Esquerda: Cadastro + Resumo Conta-Corrente & CRM --}}
    <div class="col-md-4">
        <div class="card">
            <div class="card-body text-center">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 72px; height: 72px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white);">
                    <span class="font-weight-bold" style="font-size: 1.65rem; color: var(--brand-primary, #455e36);">
                        {{ strtoupper(substr($tutor->name, 0, 1)) }}
                    </span>
                </div>
                <h5 class="font-weight-bold mb-1">{{ $tutor->name }}</h5>
                <div class="mb-2">
                    <span class="badge {{ $statusBadgeMap[$indicators['commercial_status'] ?? 'sem_compras'] ?? 'badge-secondary' }}">
                        {{ $indicators['commercial_status_label'] ?? 'Sem compras' }}
                    </span>
                    <small class="text-muted ml-1">desde {{ $tutor->created_at->format('d/m/Y') }}</small>
                </div>

                <hr class="my-2">

                <div class="text-left small">
                    <div class="mb-1"><i class="fas fa-id-card text-muted mr-2" style="width: 16px;"></i>{{ $tutor->cpf ?: 'CPF não informado' }}</div>
                    @if($tutor->birth_date)
                    <div class="mb-1"><i class="fas fa-birthday-cake text-muted mr-2" style="width: 16px;"></i>Nascimento: {{ $tutor->birth_date->format('d/m/Y') }}</div>
                    @endif
                    <div class="mb-1"><i class="fas fa-phone text-muted mr-2" style="width: 16px;"></i>{{ $tutor->phone }}</div>
                    @if($tutor->phone_secondary)
                    <div class="mb-1"><i class="fas fa-phone text-muted mr-2" style="width: 16px;"></i>{{ $tutor->phone_secondary }}</div>
                    @endif
                    <div class="mb-1"><i class="fas fa-envelope text-muted mr-2" style="width: 16px;"></i>{{ $tutor->email ?: 'E-mail não informado' }}</div>
                    @php
                        $locCity = $tutor->city?->name ?? $tutor->city;
                        $locState = $tutor->state?->uf ?? $tutor->state;
                        $locParts = array_filter([$tutor->address, $tutor->number]);
                        $locAddress = implode(', ', $locParts);
                    @endphp
                    @if($locAddress || $tutor->neighborhood || $locCity)
                    <div class="mb-1">
                        <i class="fas fa-map-marker-alt text-muted mr-2" style="width: 16px;"></i>
                        {{ $locAddress }}@if($tutor->neighborhood) - {{ $tutor->neighborhood }}@endif @if($locCity) - {{ $locCity }} {{ $locState }}@endif
                    </div>
                    @endif
                </div>

                <hr class="my-2">

                {{-- Preferências LGPD --}}
                <div class="text-left small mb-2">
                    <div class="font-weight-bold text-muted mb-1"><i class="fas fa-shield-alt mr-1"></i> Consentimentos (LGPD)</div>
                    <span class="badge {{ $tutor->whatsapp_opt_in === true ? 'badge-success' : ($tutor->whatsapp_opt_in === false ? 'badge-danger' : 'badge-secondary') }}">
                        WhatsApp: {{ $tutor->whatsapp_opt_in === true ? 'Autorizado' : ($tutor->whatsapp_opt_in === false ? 'Recusado' : 'Não confirmado') }}
                    </span>
                    <span class="badge {{ $tutor->notify_email ? 'badge-info' : 'badge-light border text-muted' }}">E-mail</span>
                    <span class="badge {{ $tutor->notify_sms ? 'badge-info' : 'badge-light border text-muted' }}">SMS</span>
                    <span class="badge {{ $tutor->portal_notify_marketing ? 'badge-primary' : 'badge-light border text-muted' }}">Marketing</span>
                </div>

                <button onclick="openEditModal({{ $tutor->id }})" class="btn btn-primary btn-sm btn-block mt-2">
                    <i class="fas fa-edit mr-1"></i> Editar Cadastro / Preferências
                </button>
            </div>
        </div>

        {{-- Card Conta-Corrente & Indicadores Comerciais --}}
        <div class="card">
            <div class="card-header py-2 bg-white">
                <strong class="small text-uppercase text-muted"><i class="fas fa-wallet text-success mr-1"></i> Posição Financeira & CRM</strong>
            </div>
            <div class="card-body py-2 px-3 small">
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span>Conta-Corrente</span>
                    <strong class="{{ $accountBalance > 0 ? 'text-success' : ($accountBalance < 0 ? 'text-danger' : 'text-dark') }}">
                        R$ {{ number_format($accountBalance, 2, ',', '.') }}
                        <span class="font-weight-normal text-muted">({{ $accountBalance > 0 ? 'Crédito' : ($accountBalance < 0 ? 'Débito' : 'Zero') }})</span>
                    </strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span>Faturas em Aberto</span>
                    <strong class="{{ ($statement['account']['open_invoices_amount'] ?? 0) > 0 ? 'text-danger' : 'text-muted' }}">
                        R$ {{ number_format($statement['account']['open_invoices_amount'] ?? 0, 2, ',', '.') }}
                        ({{ $statement['account']['open_invoices_count'] ?? 0 }})
                    </strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span>Total Gasto Histórico</span>
                    <strong>R$ {{ number_format($indicators['total_spent'] ?? 0, 2, ',', '.') }}</strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span>Ticket Médio ({{ $indicators['paid_invoices_count'] ?? 0 }}x)</span>
                    <strong>R$ {{ number_format($indicators['average_ticket'] ?? 0, 2, ',', '.') }}</strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span>Última Compra</span>
                    <strong>{{ !empty($indicators['last_purchase_at']) ? $indicators['last_purchase_at']->format('d/m/Y') : '—' }}</strong>
                </div>
                <div class="d-flex justify-content-between py-1">
                    <span>Frequência Média</span>
                    <strong>{{ !empty($indicators['avg_days_between_purchases']) ? $indicators['avg_days_between_purchases'] . ' dias' : '—' }}</strong>
                </div>

                <div class="d-flex flex-wrap mt-2" style="gap:6px;">
                    @can('tutor-account.credit')
                    <button type="button" class="btn btn-xs btn-success flex-fill" data-toggle="modal" data-target="#modalDepositCredit">
                        <i class="fas fa-plus-circle mr-1"></i> Crédito
                    </button>
                    @if(($statement['account']['debit_owed'] ?? 0) > 0)
                    <button type="button" class="btn btn-xs btn-info flex-fill" data-toggle="modal" data-target="#modalSettleDebit">
                        <i class="fas fa-hand-holding-usd mr-1"></i> Quitar
                    </button>
                    @endif
                    @endcan
                    @can('tutor-account.debit')
                    <button type="button" class="btn btn-xs btn-warning flex-fill" data-toggle="modal" data-target="#modalAuthorizeDebit">
                        <i class="fas fa-minus-circle mr-1"></i> Débito
                    </button>
                    @endcan
                    @can('tutor-account.adjust')
                    <button type="button" class="btn btn-xs btn-outline-dark flex-fill" data-toggle="modal" data-target="#modalAdjustment">
                        <i class="fas fa-balance-scale mr-1"></i> Ajuste
                    </button>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    {{-- Coluna Direita: Abas (Pets & Convênios | Extrato & Conta-Corrente | CRM & Contatos) --}}
    <div class="col-md-8">
        <ul class="nav nav-tabs mb-3" id="tutorProfileTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'resumo' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabResumo" role="tab">
                    <i class="fas fa-paw mr-1"></i> Pets & Convênios ({{ $tutor->pets->count() }})
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'extrato' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabExtrato" role="tab">
                    <i class="fas fa-file-invoice-dollar mr-1"></i> Extrato & Conta-Corrente ({{ $statement['timeline']->count() }})
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'crm' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabCrm" role="tab">
                    <i class="fas fa-comments mr-1"></i> CRM & Contatos ({{ $contacts->count() }})
                </a>
            </li>
        </ul>

        <div class="tab-content">
            {{-- ABA 1: PETS & CONVÊNIOS --}}
            <div class="tab-pane fade {{ $activeTab === 'resumo' ? 'show active' : '' }}" id="tabResumo" role="tabpanel">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-paw mr-2"></i>Pets</h5>
                        <button onclick="openNewPetModal()" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Novo Pet
                        </button>
                    </div>
                    <div class="card-body">
                        @if($tutor->pets->count() > 0)
                        <div class="row">
                            @foreach($tutor->pets as $pet)
                            <div class="col-md-6 mb-3">
                                <a href="{{ route('pets.show', $pet) }}" class="text-decoration-none">
                                    <div class="d-flex align-items-center p-3 bg-light rounded">
                                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mr-3" style="width: 48px; height: 48px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white);">
                                            <i class="fas fa-paw" style="color: var(--brand-primary, #455e36);"></i>
                                        </div>
                                        <div>
                                            <div class="font-weight-bold text-dark">{{ $pet->name }}</div>
                                            <small class="text-muted">{{ ucfirst($pet->species) }} - {{ $pet->breed ?? 'SRD' }}</small>
                                        </div>
                                    </div>
                                </a>
                            </div>
                            @endforeach
                        </div>
                        @else
                        <p class="text-muted text-center mb-0 py-4">Nenhum pet cadastrado.</p>
                        @endif
                    </div>
                </div>

                @if(feature_enabled('convenios'))
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-handshake mr-2"></i>Convênios</h5>
                        <button onclick="openConvenioModal()" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Novo Convênio
                        </button>
                    </div>
                    <div class="card-body p-0">
                        @php $subs = $tutor->convenioSubscriptions()->with('convenio', 'coveredPets.pet')->get(); @endphp
                        @if($subs->count() > 0)
                        <table class="table table-bordered table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Convênio</th>
                                    <th>Desconto</th>
                                    <th>Pets</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($subs as $sub)
                                <tr>
                                    <td>{{ $sub->convenio->name }} @if($sub->policy_number)<br><small class="text-muted">Apólice: {{ $sub->policy_number }}</small>@endif</td>
                                    <td>{{ $sub->discount_percent }}%</td>
                                    <td>
                                        @foreach($sub->coveredPets as $cp)
                                            <a href="{{ route('pets.show', $cp->pet) }}" class="badge badge-info">{{ $cp->pet->name }}</a>
                                        @endforeach
                                    </td>
                                    <td>
                                        <span class="badge {{ $sub->is_active ? 'badge-success' : 'badge-secondary' }}">
                                            {{ $sub->is_active ? 'Ativo' : 'Inativo' }}
                                        </span>
                                    </td>
                                    <td>
                                        <button onclick="editSubscription({{ $sub->id }})" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @else
                        <p class="text-muted text-center mb-0 py-4">Nenhum convênio vinculado.</p>
                        @endif
                    </div>
                </div>
                @endif

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-file-invoice mr-2"></i>Últimas Faturas</h5>
                        <div>
                            <a href="{{ route('tutors.statement', $tutor) }}" class="btn btn-sm btn-outline-success mr-1">Ver Extrato</a>
                            <a href="{{ route('invoices.create') }}?tutor_id={{ $tutor->id }}&return_to=tutor" class="btn btn-sm btn-primary">
                                <i class="fas fa-plus mr-1"></i> Nova Fatura
                            </a>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        @if($tutor->invoices->count() > 0)
                        <table class="table table-bordered table-striped table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Nº</th>
                                    <th>Valor</th>
                                    <th>Vencimento</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tutor->invoices->sortByDesc('created_at')->take(5) as $invoice)
                                <tr>
                                    <td><a href="{{ route('invoices.show', $invoice) }}" class="font-weight-bold">{{ $invoice->invoice_number }}</a></td>
                                    <td>R$ {{ number_format($invoice->total, 2, ',', '.') }}</td>
                                    <td>{{ optional($invoice->due_date)->format('d/m/Y') }}</td>
                                    <td>
                                        @php
                                            $statusLabels = ['paid' => 'Pago', 'partially_paid' => 'Parcial', 'pending' => 'Pendente', 'overdue' => 'Vencida', 'refunded' => 'Estornada', 'cancelled' => 'Cancelada'];
                                            $statusColors = ['paid' => 'badge-success', 'partially_paid' => 'badge-info', 'pending' => 'badge-warning', 'overdue' => 'badge-danger', 'refunded' => 'badge-secondary', 'cancelled' => 'badge-secondary'];
                                        @endphp
                                        <span class="badge {{ $statusColors[$invoice->status] ?? 'badge-secondary' }}">
                                            {{ $statusLabels[$invoice->status] ?? ucfirst($invoice->status) }}
                                        </span>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @else
                        <p class="text-muted text-center mb-0 py-4">Nenhuma fatura registrada.</p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ABA 2: EXTRATO CONSOLIDADO & CONTA-CORRENTE --}}
            <div class="tab-pane fade {{ $activeTab === 'extrato' ? 'show active' : '' }}" id="tabExtrato" role="tabpanel">
                <div class="card mb-3">
                    <div class="card-body py-2">
                        <form method="GET" action="{{ route('tutors.show', $tutor) }}">
                            <input type="hidden" name="tab" value="extrato">
                            <div class="row">
                                <div class="col-md-3 mb-2">
                                    <label class="small font-weight-bold mb-0">De</label>
                                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small font-weight-bold mb-0">Até</label>
                                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small font-weight-bold mb-0">Pet</label>
                                    <select name="pet_id" class="form-control form-control-sm">
                                        <option value="">Todos</option>
                                        @foreach($tutor->pets as $pet)
                                            <option value="{{ $pet->id }}" {{ (string)($filters['pet_id'] ?? '') === (string)$pet->id ? 'selected' : '' }}>{{ $pet->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small font-weight-bold mb-0">Categoria</label>
                                    <select name="category_id" class="form-control form-control-sm">
                                        <option value="">Todas</option>
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat->id }}" {{ (string)($filters['category_id'] ?? '') === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap:6px;">
                                <div class="d-flex" style="gap:6px;">
                                    <select name="status" class="form-control form-control-sm" style="width:150px;">
                                        <option value="all">Todas situações</option>
                                        <option value="paid" {{ ($filters['status'] ?? '') === 'paid' ? 'selected' : '' }}>Pago</option>
                                        <option value="pending" {{ ($filters['status'] ?? '') === 'pending' ? 'selected' : '' }}>Pendente</option>
                                        <option value="partially_paid" {{ ($filters['status'] ?? '') === 'partially_paid' ? 'selected' : '' }}>Parcial</option>
                                        <option value="overdue" {{ ($filters['status'] ?? '') === 'overdue' ? 'selected' : '' }}>Vencido</option>
                                        <option value="refunded" {{ ($filters['status'] ?? '') === 'refunded' ? 'selected' : '' }}>Estornado</option>
                                    </select>
                                    <select name="type" class="form-control form-control-sm" style="width:150px;">
                                        <option value="all">Todos eventos</option>
                                        <option value="invoices" {{ ($filters['type'] ?? '') === 'invoices' ? 'selected' : '' }}>Faturas</option>
                                        <option value="payments" {{ ($filters['type'] ?? '') === 'payments' ? 'selected' : '' }}>Pagamentos</option>
                                        <option value="account_entries" {{ ($filters['type'] ?? '') === 'account_entries' ? 'selected' : '' }}>Conta-Corrente</option>
                                        <option value="refunds" {{ ($filters['type'] ?? '') === 'refunds' ? 'selected' : '' }}>Estornos</option>
                                    </select>
                                </div>
                                <div>
                                    <a href="{{ route('tutors.show', [$tutor, 'tab' => 'extrato']) }}" class="btn btn-xs btn-outline-secondary">Limpar</a>
                                    <button type="submit" class="btn btn-xs btn-success"><i class="fas fa-filter mr-1"></i> Filtrar</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover table-sm mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Data</th>
                                    <th>Evento</th>
                                    <th>Ref.</th>
                                    <th>Descrição</th>
                                    <th class="text-right">Valor</th>
                                    <th class="text-right">Saldo CC</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($statement['timeline']->take(40) as $item)
                                <tr>
                                    <td class="text-nowrap small">{{ optional($item['date'])->format('d/m/Y H:i') }}</td>
                                    <td><span class="badge badge-light border">{{ $item['kind_label'] }}</span></td>
                                    <td class="small text-nowrap">
                                        @if(!empty($item['url']))
                                            <a href="{{ $item['url'] }}">{{ $item['reference'] }}</a>
                                        @else
                                            {{ $item['reference'] }}
                                        @endif
                                    </td>
                                    <td class="small">{{ $item['description'] }}</td>
                                    <td class="text-right font-weight-bold text-nowrap {{ $item['signed_display'] >= 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $item['signed_display'] >= 0 ? '+' : '−' }} R$ {{ number_format(abs($item['amount']), 2, ',', '.') }}
                                    </td>
                                    <td class="text-right small text-nowrap">
                                        {{ isset($item['balance_after']) ? 'R$ ' . number_format($item['balance_after'], 2, ',', '.') : '—' }}
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Sem lançamentos para os filtros selecionados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ABA 3: CRM & CONTATOS COMERCIAIS --}}
            <div class="tab-pane fade {{ $activeTab === 'crm' ? 'show active' : '' }}" id="tabCrm" role="tabpanel">
                <div class="row mb-3">
                    <div class="col-md-6 mb-2">
                        <div class="card h-100 mb-0">
                            <div class="card-header py-2 bg-white"><strong class="small"><i class="fas fa-box text-success mr-1"></i> Produtos Mais Comprados</strong></div>
                            <div class="card-body py-2 px-3 small">
                                @forelse($indicators['top_products'] ?? [] as $tp)
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-truncate mr-2">{{ $tp->name }}</span>
                                        <strong class="text-nowrap">{{ (float)$tp->qty_total }}x · R$ {{ number_format((float)$tp->revenue_total, 2, ',', '.') }}</strong>
                                    </div>
                                @empty
                                    <p class="text-muted mb-0">Nenhum produto comprado ainda.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="card h-100 mb-0">
                            <div class="card-header py-2 bg-white"><strong class="small"><i class="fas fa-cut text-info mr-1"></i> Serviços Mais Contratados</strong></div>
                            <div class="card-body py-2 px-3 small">
                                @forelse($indicators['top_services'] ?? [] as $ts)
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-truncate mr-2">{{ $ts->name }}</span>
                                        <strong class="text-nowrap">{{ (float)$ts->qty_total }}x · R$ {{ number_format((float)$ts->revenue_total, 2, ',', '.') }}</strong>
                                    </div>
                                @empty
                                    <p class="text-muted mb-0">Nenhum serviço contratado ainda.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                @can('crm.contacts.create')
                <div class="card mb-3">
                    <div class="card-header py-2 bg-white"><strong class="small"><i class="fas fa-plus-circle text-success mr-1"></i> Registrar Interação Comercial (CRM)</strong></div>
                    <div class="card-body py-2">
                        <form method="POST" action="{{ route('tutors.contacts.store', $tutor) }}">
                            @csrf
                            <div class="row">
                                <div class="col-md-3 mb-2">
                                    <label class="small mb-0">Canal</label>
                                    <select name="channel" class="form-control form-control-sm" required>
                                        <option value="whatsapp">WhatsApp</option>
                                        <option value="phone">Telefone</option>
                                        <option value="in_person">Balcão / Presencial</option>
                                        <option value="email">E-mail</option>
                                        <option value="portal">Portal</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small mb-0">Direção</label>
                                    <select name="direction" class="form-control form-control-sm" required>
                                        <option value="outbound">Enviado pela clínica</option>
                                        <option value="inbound">Recebido do tutor</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small mb-0">Categoria</label>
                                    <select name="category" class="form-control form-control-sm" required>
                                        <option value="relationship">Relacionamento</option>
                                        <option value="budget">Orçamento</option>
                                        <option value="commercial_followup">Follow-up Comercial</option>
                                        <option value="billing">Cobrança / Financeiro</option>
                                        <option value="reactivation">Reativação</option>
                                        <option value="feedback">Pós-venda</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <label class="small mb-0">Resultado</label>
                                    <select name="outcome" class="form-control form-control-sm">
                                        <option value="completed">Concluído</option>
                                        <option value="follow_up_needed">Agendar retorno</option>
                                        <option value="converted">Convertido</option>
                                        <option value="no_answer">Sem retorno</option>
                                        <option value="declined">Recusado</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-8 mb-2">
                                    <input type="text" name="subject" class="form-control form-control-sm" required maxlength="160" placeholder="Assunto da interação comercial *">
                                </div>
                                <div class="col-md-4 mb-2">
                                    <input type="datetime-local" name="next_follow_up_at" class="form-control form-control-sm" title="Próximo follow-up (opcional)">
                                </div>
                            </div>
                            <div class="form-group mb-2">
                                <textarea name="summary" class="form-control form-control-sm" rows="2" required minlength="3" placeholder="Resumo da interação (não registrar dados clínicos aqui)"></textarea>
                            </div>
                            <div class="text-right">
                                <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-save mr-1"></i> Salvar Contato</button>
                            </div>
                        </form>
                    </div>
                </div>
                @endcan

                <div class="card mb-3">
                    <div class="card-header py-2 bg-white"><strong class="small"><i class="fas fa-history mr-1"></i> Histórico de Interações Comerciais</strong></div>
                    <div class="card-body p-0">
                        @if($contacts->count() > 0)
                        <div class="list-group list-group-flush">
                            @foreach($contacts as $contact)
                            <div class="list-group-item py-2 px-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="badge badge-info">{{ $contact->channelLabel() }}</span>
                                        <span class="badge badge-light border">{{ $contact->categoryLabel() }}</span>
                                        <strong class="small ml-1">{{ $contact->subject }}</strong>
                                    </div>
                                    <small class="text-muted">{{ $contact->contacted_at->format('d/m/Y H:i') }} · {{ $contact->user?->name ?? 'Sistema' }}</small>
                                </div>
                                <p class="small mb-0 mt-1 text-dark">{{ $contact->summary }}</p>
                                @if($contact->next_follow_up_at)
                                    <small class="text-warning"><i class="fas fa-clock mr-1"></i>Retorno previsto: {{ $contact->next_follow_up_at->format('d/m/Y H:i') }}</small>
                                @endif
                            </div>
                            @endforeach
                        </div>
                        @else
                        <p class="text-muted text-center small mb-0 py-3">Nenhuma interação comercial registrada.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('modals')
@include('tutors.partials.account-modals', ['tutor' => $tutor, 'statement' => $statement])

<div class="modal fade" id="tutorModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tutorModalTitle">Editar Tutor</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('tutor-form', key('tutor-form-show'))
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="petModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="petModalTitle">Novo Pet</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('pet-form', key('pet-form-show'))
            </div>
        </div>
    </div>
</div>

@if(feature_enabled('convenios'))
<div class="modal fade" id="convenioSubscriptionModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Vincular Convênio</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('tutor-convenio-form', ['tutor' => $tutor], key('tutor-convenio-form-show'))
            </div>
        </div>
    </div>
</div>
@endif
@endpush

@push('scripts')
<script>
document.addEventListener('livewire:initialized', function() {
    Livewire.on('close-modal', function() { $('#tutorModal, #petModal, #convenioSubscriptionModal').modal('hide'); });
    Livewire.on('tutor-saved', function() { location.reload(); });
    Livewire.on('pet-saved', function() { location.reload(); });
    Livewire.on('subscription-saved', function() { location.reload(); });
    $('#convenioSubscriptionModal').on('hidden.bs.modal', function() {
        Livewire.dispatchTo('tutor-convenio-form', 'resetForm');
    });
});
function openEditModal(id) {
    Livewire.dispatch('editTutor', { id: id });
    document.getElementById('tutorModalTitle').textContent = 'Editar Tutor';
    $('#tutorModal').modal('show');
}
function openNewPetModal() {
    Livewire.dispatch('createPetForTutor', { tutorId: {{ $tutor->id }} });
    document.getElementById('petModalTitle').textContent = 'Novo Pet';
    $('#petModal').modal('show');
}
function openConvenioModal() {
    Livewire.dispatchTo('tutor-convenio-form', 'resetForm');
    $('#convenioSubscriptionModal').modal('show');
}
function editSubscription(id) {
    Livewire.dispatchTo('tutor-convenio-form', 'editSubscription', { subscriptionId: id });
    $('#convenioSubscriptionModal').modal('show');
}
</script>
@endpush
