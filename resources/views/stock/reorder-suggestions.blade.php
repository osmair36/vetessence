@extends('layouts.adminlte', ['title' => 'Sugestão de Reposição'])

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap: .5rem;">
        <h3 class="card-title mb-0"><i class="fas fa-shopping-cart mr-1"></i> Sugestão de Reposição — Estoque Inteligente</h3>
        <div class="card-tools">
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-file-invoice mr-1"></i> Pedidos de Compra
            </a>
            <a href="{{ route('stock.index') }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left mr-1"></i> Voltar
            </a>
        </div>
    </div>
    <div class="card-body">
        @if($suggestions->isEmpty())
            <p class="text-center text-muted my-4">Nenhum produto abaixo do ponto de reposição ou estoque mínimo no momento.</p>
        @else
            <form method="POST" action="{{ route('stock.reorder.convert') }}" id="reorder-convert-form">
                @csrf
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-sm border">
                        <thead>
                            <tr>
                                @can('stock.reorder.convert')
                                    <th class="text-center" style="width: 36px;">
                                        <input type="checkbox" id="select-all-reorder" checked title="Selecionar todos">
                                    </th>
                                @endcan
                                <th>Produto</th>
                                <th>Fornecedor</th>
                                <th class="text-right">Estoque</th>
                                <th class="text-right">Consumo/Dia</th>
                                <th class="text-right">Ponto Rep. / Mín.</th>
                                <th class="text-right">Em Pedido Aberto</th>
                                <th class="text-center">Lotes a Vencer</th>
                                <th class="text-right" style="width: 130px;">Qtd. Comprar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($suggestions as $idx => $item)
                            <tr>
                                @can('stock.reorder.convert')
                                    <td class="text-center align-middle">
                                        <input type="checkbox" class="reorder-check" data-row="{{ $idx }}" checked>
                                    </td>
                                @endcan
                                <td class="align-middle">
                                    <strong>{{ $item->product->name }}</strong>
                                    @if($item->product->sku)
                                        <small class="text-muted d-block">SKU: {{ $item->product->sku }}</small>
                                    @endif
                                </td>
                                <td class="align-middle">{{ $item->supplier->name ?? 'Sem fornecedor' }}</td>
                                <td class="text-right align-middle text-danger font-weight-bold">{{ number_format($item->current_stock, 2, ',', '.') }}</td>
                                <td class="text-right align-middle">{{ number_format($item->avg_daily_consumption, 2, ',', '.') }}/dia</td>
                                <td class="text-right align-middle">{{ number_format($item->reorder_point, 2, ',', '.') }}</td>
                                <td class="text-right align-middle">
                                    @if($item->pending_po_quantity > 0)
                                        <span class="badge badge-info">{{ number_format($item->pending_po_quantity, 2, ',', '.') }}</span>
                                    @else
                                        <span class="text-muted">0</span>
                                    @endif
                                </td>
                                <td class="text-center align-middle">
                                    @if($item->expiring_batches_count > 0)
                                        <span class="badge badge-warning" title="Lotes vencendo em até 30 dias">
                                            {{ $item->expiring_batches_count }} lote(s) ({{ number_format($item->expiring_batches_qty, 0, ',', '.') }})
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right align-middle">
                                    @can('stock.reorder.convert')
                                        <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $item->product->id }}" class="reorder-input-{{ $idx }}">
                                        <input type="number" name="items[{{ $idx }}][quantity]" value="{{ $item->suggested_quantity }}" min="1" step="1" class="form-control form-control-sm text-right font-weight-bold text-success reorder-input-{{ $idx }}">
                                    @else
                                        <span class="font-weight-bold text-success">{{ $item->suggested_quantity }}</span>
                                    @endcan
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @can('stock.reorder.convert')
                <div class="d-flex flex-wrap justify-content-between align-items-end border-top pt-3 mt-2" style="gap: .75rem;">
                    <div class="form-group mb-0" style="min-width: 260px;">
                        <label class="small font-weight-bold mb-1">Fornecedor padrão (para itens sem vínculo)</label>
                        <select name="supplier_id" class="form-control form-control-sm">
                            <option value="">Usar fornecedor de cada produto</option>
                            @foreach($suppliers ?? [] as $sup)
                                <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-file-signature mr-1"></i> Gerar Pedido(s) de Compra em Rascunho
                    </button>
                </div>
                @endcan
            </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const selectAll = document.getElementById('select-all-reorder');
    const checks = document.querySelectorAll('.reorder-check');
    function syncRow(cb) {
        const idx = cb.getAttribute('data-row');
        document.querySelectorAll('.reorder-input-' + idx).forEach((el) => {
            el.disabled = !cb.checked;
        });
    }
    checks.forEach((cb) => {
        cb.addEventListener('change', () => syncRow(cb));
        syncRow(cb);
    });
    if (selectAll) {
        selectAll.addEventListener('change', () => {
            checks.forEach((cb) => {
                cb.checked = selectAll.checked;
                syncRow(cb);
            });
        });
    }
})();
</script>
@endpush
