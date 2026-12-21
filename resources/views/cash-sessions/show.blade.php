@extends('layouts.adminlte', ['title' => 'Sessão de Caixa #' . $cashSession->id])

@section('content')
<div class="row">
    <div class="col-md-5">
        <div class="card card-outline card-{{ $cashSession->isOpen() ? 'success' : 'secondary' }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">
                    <i class="fas fa-cash-register mr-1"></i>
                    {{ $cashSession->cashRegister->name ?? 'Caixa' }} — Sessão #{{ $cashSession->id }}
                </h3>
                <span class="badge badge-{{ $cashSession->isOpen() ? 'success' : 'secondary' }}">
                    {{ $cashSession->isOpen() ? 'ABERTO' : 'FECHADO' }}
                </span>
            </div>
            <div class="card-body">
                <p class="mb-1"><strong>Operador abertura:</strong> {{ $cashSession->opener->name ?? '-' }} ({{ $cashSession->opened_at?->format('d/m/Y H:i') }})</p>
                @if($cashSession->closed_at)
                <p class="mb-1"><strong>Fechado por:</strong> {{ $cashSession->closer->name ?? '-' }} ({{ $cashSession->closed_at->format('d/m/Y H:i') }})</p>
                @endif

                <hr>
                <table class="table table-sm">
                    <tr><td>Saldo Inicial (Fundo)</td><td class="text-right">R$ {{ number_format($summary['opening_balance'], 2, ',', '.') }}</td></tr>
                    <tr><td>Vendas em Dinheiro</td><td class="text-right text-success">+ R$ {{ number_format($summary['cash_sales_total'], 2, ',', '.') }}</td></tr>
                    <tr><td>Suprimentos</td><td class="text-right text-info">+ R$ {{ number_format($summary['supplies_total'], 2, ',', '.') }}</td></tr>
                    <tr><td>Sangrias</td><td class="text-right text-warning">- R$ {{ number_format($summary['bleeds_total'], 2, ',', '.') }}</td></tr>
                    <tr><td>Estornos em Dinheiro</td><td class="text-right text-danger">- R$ {{ number_format($summary['cash_refunds_total'], 2, ',', '.') }}</td></tr>
                    <tr class="table-active"><td><strong>Saldo Esperado em Dinheiro</strong></td><td class="text-right"><strong>R$ {{ number_format($summary['expected_cash_balance'], 2, ',', '.') }}</strong></td></tr>
                    @if(!$cashSession->isOpen())
                    <tr><td>Saldo Conferido</td><td class="text-right"><strong>R$ {{ number_format((float) $cashSession->counted_balance, 2, ',', '.') }}</strong></td></tr>
                    <tr>
                        <td>Divergência</td>
                        <td class="text-right">
                            <strong class="{{ (float) $cashSession->divergence_amount == 0.0 ? 'text-success' : 'text-danger' }}">
                                R$ {{ number_format((float) $cashSession->divergence_amount, 2, ',', '.') }}
                            </strong>
                        </td>
                    </tr>
                    @endif
                </table>

                @if($cashSession->divergence_justification)
                <div class="alert alert-warning small">
                    <strong>Justificativa da divergência:</strong> {{ $cashSession->divergence_justification }}
                </div>
                @endif

                <h6 class="font-weight-bold mt-3">Recebimentos por Forma de Pagamento</h6>
                <ul class="list-group list-group-flush small mb-3">
                    @forelse($summary['sales_by_method'] as $method => $amt)
                    <li class="list-group-item d-flex justify-content-between px-0 py-1">
                        <span>{{ ucfirst(str_replace('_', ' ', $method)) }}</span>
                        <strong>R$ {{ number_format($amt, 2, ',', '.') }}</strong>
                    </li>
                    @empty
                    <li class="list-group-item px-0 py-1 text-muted">Nenhuma venda registrada nesta sessão.</li>
                    @endforelse
                </ul>

                <div class="d-flex flex-wrap" style="gap: 8px;">
                    @can('cash-register.reports')
                    <a href="{{ route('cash-sessions.report', $cashSession) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-print mr-1"></i> Imprimir Relatório
                    </a>
                    <a href="{{ route('cash-sessions.pdf', $cashSession) }}" class="btn btn-sm btn-outline-danger">
                        <i class="fas fa-file-pdf mr-1"></i> Exportar PDF
                    </a>
                    @endcan
                </div>
            </div>
        </div>

        @if($cashSession->isOpen())
        <div class="card card-outline card-warning">
            <div class="card-header"><h3 class="card-title">Operações do Turno</h3></div>
            <div class="card-body">
                @can('cash-register.supply')
                <form method="POST" action="{{ route('cash-sessions.supply', $cashSession) }}" class="mb-3 pb-3 border-bottom">
                    @csrf
                    <h6 class="font-weight-bold text-info">Registrar Suprimento</h6>
                    <div class="form-row">
                        <div class="col-4"><input type="number" name="amount" class="form-control form-control-sm" min="0.01" step="0.01" placeholder="Valor (R$)" required></div>
                        <div class="col-8"><input type="text" name="justification" class="form-control form-control-sm" placeholder="Justificativa obrigatória" required></div>
                    </div>
                    <button type="submit" class="btn btn-xs btn-info mt-2">Registrar Suprimento</button>
                </form>
                @endcan

                @can('cash-register.bleed')
                <form method="POST" action="{{ route('cash-sessions.bleed', $cashSession) }}" class="mb-3 pb-3 border-bottom">
                    @csrf
                    <h6 class="font-weight-bold text-warning">Registrar Sangria</h6>
                    <div class="form-row">
                        <div class="col-4"><input type="number" name="amount" class="form-control form-control-sm" min="0.01" step="0.01" placeholder="Valor (R$)" required></div>
                        <div class="col-8"><input type="text" name="justification" class="form-control form-control-sm" placeholder="Justificativa obrigatória" required></div>
                    </div>
                    <button type="submit" class="btn btn-xs btn-warning mt-2">Registrar Sangria</button>
                </form>
                @endcan

                @can('cash-register.close')
                <form method="POST" action="{{ route('cash-sessions.close', $cashSession) }}">
                    @csrf
                    <h6 class="font-weight-bold text-danger">Fechamento e Conferência de Caixa</h6>
                    <div class="form-group mb-2">
                        <label class="small">Valor Conferido em Espécie na Gaveta (R$)</label>
                        <input type="number" name="counted_balance" class="form-control form-control-sm" min="0" step="0.01" value="{{ number_format($summary['expected_cash_balance'], 2, '.', '') }}" required>
                    </div>
                    <div class="form-group mb-2">
                        <label class="small">Justificativa de divergência (obrigatória se valor conferido diferir do esperado)</label>
                        <textarea name="divergence_justification" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger btn-sm btn-block font-weight-bold">
                        <i class="fas fa-lock mr-1"></i> Encerrar e Fechar Caixa
                    </button>
                </form>
                @endcan
            </div>
        </div>
        @endif
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-list mr-1"></i> Livro de Movimentações ({{ $cashSession->movements->count() }})</h3>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Horário</th>
                            <th>Tipo</th>
                            <th>Método</th>
                            <th>Descrição / Justificativa</th>
                            <th>Operador</th>
                            <th class="text-right">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cashSession->movements as $m)
                        <tr>
                            <td class="text-nowrap">{{ $m->occurred_at?->format('H:i:s') }}</td>
                            <td><span class="badge badge-{{ $m->isOutflow() ? 'danger' : 'success' }}">{{ $m->type_label }}</span></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $m->payment_method)) }}</td>
                            <td>
                                {{ $m->description }}
                                @if($m->justification)
                                    <br><small class="text-muted">{{ $m->justification }}</small>
                                @endif
                            </td>
                            <td><small>{{ $m->user->name ?? '-' }}</small></td>
                            <td class="text-right text-nowrap font-weight-bold {{ $m->isOutflow() ? 'text-danger' : 'text-success' }}">
                                {{ $m->isOutflow() ? '-' : '+' }} R$ {{ number_format((float) $m->amount, 2, ',', '.') }}
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nenhuma movimentação registrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
