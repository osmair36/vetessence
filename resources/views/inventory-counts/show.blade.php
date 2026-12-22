@extends('layouts.adminlte', ['title' => 'Inventário ' . $count->count_number])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: .5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-clipboard-check text-primary mr-1"></i> Sessão <code>{{ $count->count_number }}</code>
                @php
                    $badge = match ($count->status) {
                        'in_progress' => 'badge-warning',
                        'awaiting_approval' => 'badge-info',
                        'approved' => 'badge-success',
                        default => 'badge-secondary',
                    };
                @endphp
                <span class="badge {{ $badge }} ml-1">{{ $count->statusLabel() }}</span>
            </h4>
            <small class="text-muted">
                Iniciado por {{ $count->starter->name ?? '-' }} em {{ $count->started_at?->format('d/m/Y H:i') }}
                @if($count->approved_at)
                    · Aprovado por {{ $count->approver->name ?? '-' }} em {{ $count->approved_at->format('d/m/Y H:i') }}
                @endif
            </small>
        </div>
        <div class="d-flex flex-wrap" style="gap: .5rem;">
            <a href="{{ route('inventory-counts.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left mr-1"></i> Voltar
            </a>
        </div>
    </div>

    @php
        $countedItems = $count->items->filter(fn ($i) => $i->counted_quantity !== null);
        $divergentItems = $countedItems->filter(fn ($i) => abs((float) $i->divergence) > 0.0001);
        $totalDivValue = $countedItems->sum(fn ($i) => (float) ($i->divergence_value ?? 0));
    @endphp

    <div class="row mb-3">
        <div class="col-md-3 col-6 mb-2">
            <div class="small-box bg-light border mb-0">
                <div class="inner">
                    <h4>{{ $count->items->count() }}</h4>
                    <p class="mb-0 text-muted small">Itens na Sessão</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="small-box bg-light border mb-0">
                <div class="inner">
                    <h4>{{ $countedItems->count() }}</h4>
                    <p class="mb-0 text-muted small">Itens Contados</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="small-box bg-light border mb-0">
                <div class="inner">
                    <h4 class="{{ $divergentItems->count() > 0 ? 'text-danger' : 'text-success' }}">{{ $divergentItems->count() }}</h4>
                    <p class="mb-0 text-muted small">Itens com Divergência</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6 mb-2">
            <div class="small-box bg-light border mb-0">
                <div class="inner">
                    <h4 class="{{ $totalDivValue < 0 ? 'text-danger' : ($totalDivValue > 0 ? 'text-success' : 'text-dark') }}">
                        R$ {{ number_format($totalDivValue, 2, ',', '.') }}
                    </h4>
                    <p class="mb-0 text-muted small">Impacto Financeiro (Custo)</p>
                </div>
            </div>
        </div>
    </div>

    @if($count->status === 'in_progress')
        @can('inventory-counts.create')
        <div class="row">
            <div class="col-lg-5 mb-3">
                <div class="card card-outline card-success h-100">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-barcode mr-1"></i> Contagem Rápida via Scanner (+1)</h3>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('inventory-counts.record', $count) }}" autocomplete="off">
                            @csrf
                            <input type="hidden" name="counted_quantity" value="1">
                            <input type="hidden" name="increment" value="1">
                            <div class="form-group">
                                <label class="font-weight-bold">Bipar código de barras ou SKU</label>
                                <div class="input-group">
                                    <input type="text" name="code" class="form-control" placeholder="Bipe o item para somar +1..." autofocus required>
                                    <div class="input-group-append">
                                        <button type="submit" class="btn btn-success"><i class="fas fa-plus"></i> +1</button>
                                    </div>
                                </div>
                                <small class="form-text text-muted">Cada leitura incrementa automaticamente a quantidade contada do item.</small>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 mb-3">
                <div class="card card-outline card-primary h-100">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-edit mr-1"></i> Lançamento Manual de Quantidade Contada</h3>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('inventory-counts.record', $count) }}" class="form-row align-items-end">
                            @csrf
                            <div class="form-group col-md-5">
                                <label class="font-weight-bold">Produto</label>
                                <select name="product_id" class="form-control" required>
                                    <option value="">Selecione...</option>
                                    @foreach($products as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }} {{ $p->sku ? "({$p->sku})" : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-3">
                                <label class="font-weight-bold">Qtd. Contada</label>
                                <input type="number" name="counted_quantity" step="0.01" min="0" class="form-control" required>
                            </div>
                            <div class="form-group col-md-2">
                                <label class="font-weight-bold">Obs.</label>
                                <input type="text" name="notes" class="form-control" placeholder="Opcional">
                            </div>
                            <div class="form-group col-md-2">
                                <button type="submit" class="btn btn-primary btn-block">Salvar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        @endcan
    @endif

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem;">
            <h3 class="card-title mb-0"><i class="fas fa-table mr-1"></i> Itens Conferidos e Divergências</h3>
            <div class="d-flex flex-wrap" style="gap:.5rem;">
                @if($count->status === 'in_progress')
                    @can('inventory-counts.create')
                    <form method="POST" action="{{ route('inventory-counts.submit', $count) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-info btn-sm">
                            <i class="fas fa-paper-plane mr-1"></i> Enviar para Aprovação
                        </button>
                    </form>
                    @endcan
                @endif

                @if($count->status === 'awaiting_approval')
                    @can('inventory-counts.approve')
                    <form method="POST" action="{{ route('inventory-counts.approve', $count) }}" class="d-inline-flex align-items-center" style="gap:.4rem;">
                        @csrf
                        <input type="text" name="approval_notes" class="form-control form-control-sm" placeholder="Justificativa / parecer da aprovação" style="width: 240px;">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="fas fa-check-double mr-1"></i> Aprovar e Aplicar Ajustes
                        </button>
                    </form>
                    @else
                        <span class="badge badge-warning p-2">Aguardando usuário com permissão de aprovação de inventário</span>
                    @endcan
                @endif
            </div>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-sm table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>SKU / Barras</th>
                        <th class="text-right">Saldo Sistema</th>
                        <th class="text-right">Qtd. Contada</th>
                        <th class="text-right">Divergência</th>
                        <th class="text-right">Valor (Custo)</th>
                        <th>Conferido por</th>
                        <th>Mov. Oficial</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($count->items as $item)
                        @php
                            $div = $item->divergence !== null ? (float) $item->divergence : null;
                            $rowClass = ($div !== null && abs($div) > 0.0001) ? ($div < 0 ? 'table-danger' : 'table-warning') : '';
                        @endphp
                        <tr class="{{ $rowClass }}">
                            <td class="font-weight-bold">{{ $item->product->name ?? '-' }}</td>
                            <td>
                                <small><code>{{ $item->product->sku ?: ($item->product->barcode ?: '-') }}</code></small>
                            </td>
                            <td class="text-right">{{ number_format((float) $item->expected_quantity, 2, ',', '.') }}</td>
                            <td class="text-right font-weight-bold">
                                {{ $item->counted_quantity !== null ? number_format((float) $item->counted_quantity, 2, ',', '.') : '—' }}
                            </td>
                            <td class="text-right font-weight-bold">
                                @if($div === null)
                                    <span class="text-muted">Pendente</span>
                                @elseif(abs($div) < 0.0001)
                                    <span class="text-success">0,00</span>
                                @else
                                    <span class="{{ $div < 0 ? 'text-danger' : 'text-primary' }}">
                                        {{ $div > 0 ? '+' : '' }}{{ number_format($div, 2, ',', '.') }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-right">
                                {{ $item->divergence_value !== null ? 'R$ ' . number_format((float) $item->divergence_value, 2, ',', '.') : '—' }}
                            </td>
                            <td><small>{{ $item->counter->name ?? '-' }}</small></td>
                            <td>
                                @if($item->stock_movement_id)
                                    <span class="badge badge-success">#{{ $item->stock_movement_id }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Nenhum item lançado nesta sessão. Use o scanner ou o formulário manual acima.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
