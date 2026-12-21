@extends('layouts.adminlte', ['title' => 'Caixa / Turnos'])

@section('content')
<div class="row">
    <div class="col-md-5">
        <div class="card card-outline card-success">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-cash-register mr-1"></i> Seu Turno Atual</h3>
            </div>
            <div class="card-body">
                @if($activeSession)
                    <div class="alert alert-success py-2">
                        <strong><i class="fas fa-lock-open mr-1"></i> Caixa Aberto:</strong> {{ $activeSession->cashRegister->name ?? 'Caixa' }}
                        <br><small>Aberto em {{ $activeSession->opened_at->format('d/m/Y H:i') }} por {{ $activeSession->opener->name ?? '-' }}</small>
                    </div>
                    <table class="table table-sm mb-3">
                        <tr><td>Saldo Inicial</td><td class="text-right"><strong>R$ {{ number_format($activeSummary['opening_balance'], 2, ',', '.') }}</strong></td></tr>
                        <tr><td>Vendas em Dinheiro</td><td class="text-right text-success">+ R$ {{ number_format($activeSummary['cash_sales_total'], 2, ',', '.') }}</td></tr>
                        <tr><td>Suprimentos</td><td class="text-right text-info">+ R$ {{ number_format($activeSummary['supplies_total'], 2, ',', '.') }}</td></tr>
                        <tr><td>Sangrias / Estornos (Espécie)</td><td class="text-right text-danger">- R$ {{ number_format($activeSummary['bleeds_total'] + $activeSummary['cash_refunds_total'], 2, ',', '.') }}</td></tr>
                        <tr class="table-active"><td><strong>Esperado em Gaveta</strong></td><td class="text-right"><strong>R$ {{ number_format($activeSummary['expected_cash_balance'], 2, ',', '.') }}</strong></td></tr>
                    </table>
                    <div class="d-flex" style="gap: 8px;">
                        <a href="{{ route('pdv.index') }}" class="btn btn-success flex-fill"><i class="fas fa-shopping-cart mr-1"></i> Ir para o PDV</a>
                        <a href="{{ route('cash-sessions.show', $activeSession) }}" class="btn btn-primary flex-fill"><i class="fas fa-clipboard-check mr-1"></i> Conferir / Fechar</a>
                    </div>
                @else
                    @can('cash-register.open')
                    <form method="POST" action="{{ route('cash-sessions.open') }}">
                        @csrf
                        <div class="form-group">
                            <label>Terminal de Caixa</label>
                            <select name="cash_register_id" class="form-control" required>
                                @foreach($registers as $reg)
                                    <option value="{{ $reg->id }}" {{ $reg->openSession ? 'disabled' : '' }}>
                                        {{ $reg->name }} ({{ $reg->code }}) {{ $reg->openSession ? '— Em uso por ' . ($reg->openSession->opener->name ?? 'outro operador') : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Saldo Inicial em Dinheiro (R$)</label>
                            <input type="number" name="opening_balance" class="form-control" min="0" step="0.01" value="0.00" required>
                        </div>
                        <div class="form-group">
                            <label>Observações (opcional)</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-success btn-block font-weight-bold">
                            <i class="fas fa-lock-open mr-1"></i> Abrir Sessão de Caixa
                        </button>
                    </form>
                    @else
                    <p class="text-muted mb-0">Você não possui permissão para abrir uma sessão de caixa.</p>
                    @endcan
                @endif
            </div>
        </div>

        @can('cash-register.open')
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-desktop mr-1"></i> Cadastrar Novo Terminal de Caixa</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('cash-sessions.registers.store') }}">
                    @csrf
                    <div class="form-row">
                        <div class="col-7 mb-2">
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Ex: Caixa Recepção 2" required>
                        </div>
                        <div class="col-5 mb-2">
                            <input type="text" name="code" class="form-control form-control-sm" placeholder="Código (CX-02)" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary btn-block">Adicionar Terminal</button>
                </form>
            </div>
        </div>
        @endcan
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title"><i class="fas fa-history mr-1"></i> Histórico de Sessões de Caixa</h3>
                <form method="GET" class="form-inline">
                    <select name="status" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
                        <option value="">Todos os status</option>
                        <option value="open" {{ request('status') === 'open' ? 'selected' : '' }}>Abertos</option>
                        <option value="closed" {{ request('status') === 'closed' ? 'selected' : '' }}>Fechados</option>
                    </select>
                </form>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Caixa / Operador</th>
                            <th>Abertura / Fechamento</th>
                            <th class="text-right">Esperado</th>
                            <th class="text-right">Divergência</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sessions as $s)
                        <tr>
                            <td>#{{ $s->id }}</td>
                            <td>
                                <strong>{{ $s->cashRegister->name ?? '-' }}</strong>
                                <br><small class="text-muted">{{ $s->opener->name ?? '-' }}</small>
                            </td>
                            <td>
                                <small>{{ $s->opened_at?->format('d/m/Y H:i') }}</small>
                                @if($s->closed_at)
                                    <br><small class="text-muted">Fech: {{ $s->closed_at->format('d/m/Y H:i') }}</small>
                                @endif
                            </td>
                            <td class="text-right">R$ {{ number_format((float) $s->expected_balance, 2, ',', '.') }}</td>
                            <td class="text-right">
                                @if((float) $s->divergence_amount != 0.0)
                                    <span class="badge badge-danger">R$ {{ number_format((float) $s->divergence_amount, 2, ',', '.') }}</span>
                                @else
                                    <span class="text-muted">R$ 0,00</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-{{ $s->isOpen() ? 'success' : 'secondary' }}">
                                    {{ $s->isOpen() ? 'Aberto' : 'Fechado' }}
                                </span>
                            </td>
                            <td class="text-right text-nowrap">
                                <a href="{{ route('cash-sessions.show', $s) }}" class="btn btn-xs btn-primary">Abrir</a>
                                @can('cash-register.reports')
                                <a href="{{ route('cash-sessions.report', $s) }}" target="_blank" class="btn btn-xs btn-outline-secondary" title="Relatório">
                                    <i class="fas fa-print"></i>
                                </a>
                                @endcan
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Nenhuma sessão de caixa registrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($sessions->hasPages())
            <div class="card-footer">{{ $sessions->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
