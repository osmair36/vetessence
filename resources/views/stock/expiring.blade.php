@extends('layouts.adminlte', ['title' => 'Controle de Vencimento de Produtos'])

@section('content')
{{-- Configuração dos 3 Avisos Automáticos antes do Vencimento --}}
<div class="card card-outline card-primary">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-bell mr-1"></i> Configuração dos 3 Avisos Automáticos antes do Vencimento</h3>
        <div class="card-tools">
            <a href="{{ route('products.index') }}" class="btn btn-primary btn-sm mr-1">
                <i class="fas fa-plus mr-1"></i> Cadastrar Novo Produto
            </a>
            <a href="{{ route('stock.expiring.print', ['days' => $days]) }}" target="_blank" class="btn btn-secondary btn-sm">
                <i class="fas fa-print"></i> Imprimir
            </a>
            <a href="{{ route('stock.expiring.pdf', ['days' => $days]) }}" class="btn btn-success btn-sm">
                <i class="fas fa-file-pdf"></i> PDF
            </a>
        </div>
    </div>
    <div class="card-body py-2">
        <form method="POST" action="{{ route('stock.expiring.settings') }}" class="form-row align-items-end">
            @csrf
            <div class="col-md-3">
                <label class="small mb-1">1º Aviso (dias antes)</label>
                <input type="number" name="alert_1_days" min="1" max="730" required class="form-control form-control-sm" value="{{ old('alert_1_days', $alertDays['stage_1'] ?? 30) }}">
            </div>
            <div class="col-md-3">
                <label class="small mb-1">2º Aviso (dias antes)</label>
                <input type="number" name="alert_2_days" min="1" max="730" required class="form-control form-control-sm" value="{{ old('alert_2_days', $alertDays['stage_2'] ?? 15) }}">
            </div>
            <div class="col-md-3">
                <label class="small mb-1">3º Aviso (dias antes)</label>
                <input type="number" name="alert_3_days" min="1" max="730" required class="form-control form-control-sm" value="{{ old('alert_3_days', $alertDays['stage_3'] ?? 7) }}">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary btn-sm btn-block">
                    <i class="fas fa-save mr-1"></i> Salvar Antecedências
                </button>
            </div>
        </form>
        <small class="text-muted d-block mt-2">
            Os 3 avisos são internos para a equipe da clínica (Dashboard, sino superior e histórico abaixo), sem duplicidade por produto/validade/etapa.
        </small>
    </div>
</div>

{{-- Produtos Já Vencidos --}}
<div class="card card-outline card-danger">
    <div class="card-header">
        <h3 class="card-title text-danger font-weight-bold">
            <i class="fas fa-exclamation-triangle mr-1"></i> Produtos Vencidos ({{ $expiredProducts->count() }})
        </h3>
    </div>
    <div class="card-body p-0">
        @if($expiredProducts->isEmpty())
            <p class="text-center text-muted py-3 mb-0"><i class="fas fa-check-circle text-success mr-1"></i> Nenhum produto vencido no momento.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Tipo / Fabricante</th>
                            <th>Lote</th>
                            <th>Validade</th>
                            <th>Situação</th>
                            <th>Estoque</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($expiredProducts as $ep)
                        <tr class="table-danger">
                            <td><strong>{{ $ep->name }}</strong></td>
                            <td>
                                {{ $ep->product_type_label }}
                                @if($ep->manufacturer)<br><small class="text-muted">{{ $ep->manufacturer }}</small>@endif
                            </td>
                            <td>{{ $ep->batch_number ?: ($ep->lot_number ?: '-') }}</td>
                            <td class="font-weight-bold text-danger">{{ $ep->expiration_date->format('d/m/Y') }}</td>
                            <td><span class="badge badge-danger">Vencido há {{ abs($ep->days_to_expiry ?? 0) }} dia(s)</span></td>
                            <td>{{ $ep->formatted_stock }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

{{-- Produtos Próximos ao Vencimento --}}
<div class="card card-outline card-warning">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-calendar-times mr-1"></i> Produtos Próximos ao Vencimento ({{ $products->count() }})</h3>
        <div class="card-tools">
            <form method="GET" class="form-inline">
                <label class="mr-2 small">Janela:</label>
                <select name="days" class="form-control form-control-sm" onchange="this.form.submit()">
                    @foreach(array_unique([7, 15, 30, 60, 90, 180, $days]) as $optDay)
                        <option value="{{ $optDay }}" {{ $days == $optDay ? 'selected' : '' }}>{{ $optDay }} dias</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>
    <div class="card-body">
        @if($products->isEmpty())
            <p class="text-center text-muted mb-0">Nenhum produto próximo ao vencimento nos próximos {{ $days }} dias.</p>
        @else
            <table class="table table-bordered table-striped table-sm">
                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Tipo / Fabricante</th>
                        <th>Lote</th>
                        <th>Validade</th>
                        <th>Dias Restantes</th>
                        <th>Estoque</th>
                        <th>Valor Estimado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($products as $item)
                    <tr>
                        <td><strong>{{ $item->product->name }}</strong></td>
                        <td>
                            {{ $item->product->product_type_label }}
                            @if($item->product->manufacturer)<br><small class="text-muted">{{ $item->product->manufacturer }}</small>@endif
                        </td>
                        <td>{{ $item->batch_number ?: ($item->product->lot_number ?: '-') }}</td>
                        <td>{{ $item->product->expiration_date->format('d/m/Y') }}</td>
                        <td>
                            <span class="badge {{ $item->days_to_expiry <= ($alertDays['stage_3'] ?? 7) ? 'badge-danger' : ($item->days_to_expiry <= ($alertDays['stage_2'] ?? 15) ? 'badge-warning' : 'badge-info') }}">
                                {{ $item->days_to_expiry === 0 ? 'Vence hoje' : $item->days_to_expiry . ' dia(s)' }}
                            </span>
                        </td>
                        <td>{{ $item->product->formatted_stock }}</td>
                        <td>R$ {{ number_format((float) $item->total_value, 2, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

{{-- Histórico de Avisos Gerados --}}
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-history mr-1"></i> Histórico de Avisos Automáticos Gerados ({{ $recentHistory->count() }})</h3>
    </div>
    <div class="card-body p-0">
        @if($recentHistory->isEmpty())
            <p class="text-center text-muted py-3 mb-0">Nenhum aviso gerado ainda.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Validade</th>
                            <th>Etapa do Aviso</th>
                            <th>Gerado em</th>
                            <th>Situação</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentHistory as $alert)
                        <tr>
                            <td><strong>{{ $alert->product?->name ?? '-' }}</strong></td>
                            <td>{{ $alert->expiration_date?->format('d/m/Y') ?? '-' }}</td>
                            <td><span class="badge badge-{{ $alert->stage_badge }}">{{ $alert->stage_label }}</span></td>
                            <td>{{ $alert->triggered_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>
                                @if($alert->status === \App\Models\ProductExpiryAlert::STATUS_ACKNOWLEDGED)
                                    <span class="badge badge-success">Ciente</span>
                                    <br><small class="text-muted">{{ $alert->acknowledgedBy?->name ?? '' }} {{ $alert->acknowledged_at?->format('d/m H:i') }}</small>
                                @elseif($alert->status === \App\Models\ProductExpiryAlert::STATUS_RESOLVED)
                                    <span class="badge badge-secondary">Resolvido</span>
                                @else
                                    <span class="badge badge-warning">Ativo</span>
                                @endif
                            </td>
                            <td>
                                @if($alert->status === \App\Models\ProductExpiryAlert::STATUS_ACTIVE)
                                    <form method="POST" action="{{ route('stock.expiring.acknowledge', $alert) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-success">
                                            <i class="fas fa-check"></i> Ciente
                                        </button>
                                    </form>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
