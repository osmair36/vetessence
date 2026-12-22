@extends('layouts.adminlte', ['title' => 'Extrato e Conta-Corrente — ' . $tutor->name])

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:8px;">
    <div>
        <h4 class="mb-0 font-weight-bold text-dark">
            <i class="fas fa-wallet text-success mr-2"></i>Extrato Consolidado & Conta-Corrente
        </h4>
        <small class="text-muted">Tutor: <strong>{{ $tutor->name }}</strong> {{ $tutor->phone ? '· ' . $tutor->phone : '' }}</small>
    </div>
    <div class="d-flex flex-wrap" style="gap:6px;">
        <a href="{{ route('tutors.show', $tutor) }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-user mr-1"></i> Voltar à Ficha
        </a>
        @can('tutor-account.credit')
        <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#modalDepositCredit">
            <i class="fas fa-plus-circle mr-1"></i> Lançar Crédito
        </button>
        @if($statement['account']['debit_owed'] > 0)
        <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#modalSettleDebit">
            <i class="fas fa-hand-holding-usd mr-1"></i> Quitar Débito
        </button>
        @endif
        @endcan
        @can('tutor-account.debit')
        <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#modalAuthorizeDebit">
            <i class="fas fa-minus-circle mr-1"></i> Autorizar Débito
        </button>
        @endcan
        @can('tutor-account.adjust')
        <button type="button" class="btn btn-outline-dark btn-sm" data-toggle="modal" data-target="#modalAdjustment">
            <i class="fas fa-balance-scale mr-1"></i> Ajuste
        </button>
        @endcan
    </div>
</div>

{{-- Resumo da Conta-Corrente (Saldo derivado do ledger) --}}
<div class="row mb-3">
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Saldo em Conta-Corrente</div>
                @php $bal = $statement['account']['balance']; @endphp
                <div class="h4 font-weight-bold mb-0 {{ $bal > 0 ? 'text-success' : ($bal < 0 ? 'text-danger' : 'text-dark') }}">
                    R$ {{ number_format($bal, 2, ',', '.') }}
                </div>
                <small class="text-muted">
                    {{ $bal > 0 ? 'Crédito disponível' : ($bal < 0 ? 'Saldo devedor' : 'Zerado') }}
                </small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Faturas em Aberto</div>
                <div class="h4 font-weight-bold text-danger mb-0">R$ {{ number_format($statement['account']['open_invoices_amount'], 2, ',', '.') }}</div>
                <small class="text-muted">{{ $statement['account']['open_invoices_count'] }} fatura(s)</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Faturado (Filtro)</div>
                <div class="h4 font-weight-bold text-dark mb-0">R$ {{ number_format($statement['filtered']['billed'], 2, ',', '.') }}</div>
                <small class="text-success">Pago: R$ {{ number_format($statement['filtered']['paid'], 2, ',', '.') }}</small>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Estornado (Filtro)</div>
                <div class="h4 font-weight-bold text-secondary mb-0">R$ {{ number_format($statement['filtered']['refunded'], 2, ',', '.') }}</div>
                <small class="text-muted">{{ $statement['filtered']['entries_count'] }} lançamentos no ledger</small>
            </div>
        </div>
    </div>
</div>

{{-- Filtros do Extrato --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('tutors.statement', $tutor) }}">
            <div class="row">
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Data inicial</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Data final</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Pet</label>
                    <select name="pet_id" class="form-control form-control-sm">
                        <option value="">Todos</option>
                        @foreach($tutor->pets as $pet)
                            <option value="{{ $pet->id }}" {{ (string)($filters['pet_id'] ?? '') === (string)$pet->id ? 'selected' : '' }}>{{ $pet->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Categoria</label>
                    <select name="category_id" class="form-control form-control-sm">
                        <option value="">Todas</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ (string)($filters['category_id'] ?? '') === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if(!$forcedBranchId)
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Unidade</label>
                    <select name="branch_id" class="form-control form-control-sm">
                        <option value="">Todas</option>
                        @foreach($branches as $br)
                            <option value="{{ $br->id }}" {{ (string)($filters['branch_id'] ?? '') === (string)$br->id ? 'selected' : '' }}>{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Situação / Tipo</label>
                    <select name="status" class="form-control form-control-sm">
                        <option value="all">Todas situações</option>
                        <option value="paid" {{ ($filters['status'] ?? '') === 'paid' ? 'selected' : '' }}>Pago</option>
                        <option value="pending" {{ ($filters['status'] ?? '') === 'pending' ? 'selected' : '' }}>Pendente</option>
                        <option value="partially_paid" {{ ($filters['status'] ?? '') === 'partially_paid' ? 'selected' : '' }}>Parcial</option>
                        <option value="overdue" {{ ($filters['status'] ?? '') === 'overdue' ? 'selected' : '' }}>Vencido</option>
                        <option value="refunded" {{ ($filters['status'] ?? '') === 'refunded' ? 'selected' : '' }}>Estornado</option>
                        <option value="cancelled" {{ ($filters['status'] ?? '') === 'cancelled' ? 'selected' : '' }}>Cancelado</option>
                    </select>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-1">
                <div class="btn-group btn-group-sm">
                    @php $tFilter = $filters['type'] ?? 'all'; @endphp
                    <button type="submit" name="type" value="all" class="btn {{ $tFilter === 'all' ? 'btn-success' : 'btn-outline-secondary' }}">Tudo</button>
                    <button type="submit" name="type" value="invoices" class="btn {{ $tFilter === 'invoices' ? 'btn-success' : 'btn-outline-secondary' }}">Faturas</button>
                    <button type="submit" name="type" value="payments" class="btn {{ $tFilter === 'payments' ? 'btn-success' : 'btn-outline-secondary' }}">Pagamentos</button>
                    <button type="submit" name="type" value="account_entries" class="btn {{ $tFilter === 'account_entries' ? 'btn-success' : 'btn-outline-secondary' }}">Conta-Corrente</button>
                    <button type="submit" name="type" value="refunds" class="btn {{ $tFilter === 'refunds' ? 'btn-success' : 'btn-outline-secondary' }}">Estornos</button>
                </div>
                <div>
                    <a href="{{ route('tutors.statement', $tutor) }}" class="btn btn-sm btn-outline-secondary">Limpar</a>
                    <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-filter mr-1"></i> Aplicar</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Linha do Tempo Consolidada --}}
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
        <strong><i class="fas fa-stream mr-1 text-success"></i> Movimentações Consolidadas ({{ $statement['timeline']->count() }})</strong>
        <small class="text-muted">Saldo da conta-corrente sempre derivado do livro de lançamentos imutáveis.</small>
    </div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover table-sm mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Data/Hora</th>
                    <th>Evento</th>
                    <th>Ref.</th>
                    <th>Descrição</th>
                    <th>Pet / Unidade</th>
                    <th class="text-right">Valor</th>
                    <th class="text-right">Saldo CC</th>
                </tr>
            </thead>
            <tbody>
                @forelse($statement['timeline'] as $item)
                <tr>
                    <td class="text-nowrap small">{{ optional($item['date'])->format('d/m/Y H:i') }}</td>
                    <td>
                        @php
                            $kindBadge = match($item['kind']) {
                                'invoice' => 'badge-primary',
                                'payment' => 'badge-success',
                                'refund' => 'badge-warning',
                                'account_entry' => $item['signed_display'] >= 0 ? 'badge-info' : 'badge-danger',
                                default => 'badge-secondary',
                            };
                        @endphp
                        <span class="badge {{ $kindBadge }}">{{ $item['kind_label'] }}</span>
                    </td>
                    <td class="small text-nowrap">
                        @if(!empty($item['url']))
                            <a href="{{ $item['url'] }}" class="font-weight-bold">{{ $item['reference'] }}</a>
                        @else
                            {{ $item['reference'] }}
                        @endif
                    </td>
                    <td class="small">{{ $item['description'] }}</td>
                    <td class="small text-muted">
                        {{ $item['pet_name'] ?: '—' }}
                        @if(!empty($item['branch_name']))
                            <div>{{ $item['branch_name'] }}</div>
                        @endif
                    </td>
                    <td class="text-right font-weight-bold text-nowrap {{ $item['signed_display'] >= 0 ? 'text-success' : 'text-danger' }}">
                        {{ $item['signed_display'] >= 0 ? '+' : '−' }} R$ {{ number_format(abs($item['amount']), 2, ',', '.') }}
                    </td>
                    <td class="text-right small text-nowrap">
                        @if(isset($item['balance_after']))
                            R$ {{ number_format($item['balance_after'], 2, ',', '.') }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">Nenhuma movimentação encontrada para os filtros selecionados.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@include('tutors.partials.account-modals', ['tutor' => $tutor, 'statement' => $statement])
@endsection
