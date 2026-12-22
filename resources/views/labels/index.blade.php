@extends('layouts.adminlte', ['title' => 'Etiquetas de Estoque e Códigos de Barras'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: .5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-barcode text-primary mr-1"></i> Central de Etiquetas (1D Code128 + QR Code)
            </h4>
            <small class="text-muted">Emissão e reimpressão auditada de etiquetas para produtos, lotes e recipientes fracionados em folhas A4 ou impressora térmica.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap: .5rem;">
            @can('scanner.use')
                <a href="{{ route('scanner.index') }}" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-qrcode mr-1"></i> Abrir Scanner
                </a>
            @endcan
            @can('inventory-counts.view')
                <a href="{{ route('inventory-counts.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-clipboard-check mr-1"></i> Inventário Físico
                </a>
            @endcan
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-3">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-print mr-1"></i> Configurar e Emitir Etiquetas</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('labels.print') }}" target="_blank" id="label-print-form">
                        @csrf
                        <div class="form-group">
                            <label class="font-weight-bold">Tipo de Item</label>
                            <select name="target_type" id="label-target-type" class="form-control">
                                <option value="product" {{ old('target_type', 'product') === 'product' ? 'selected' : '' }}>Produto (Catálogo / SKU / Código de Barras)</option>
                                <option value="batch" {{ old('target_type') === 'batch' ? 'selected' : '' }}>Lote Específico (FEFO / Validade)</option>
                                <option value="container" {{ old('target_type') === 'container' ? 'selected' : '' }}>Recipiente Fracionado (Aberto)</option>
                            </select>
                        </div>

                        <div class="form-group" id="target-product-group">
                            <label class="font-weight-bold">Produto</label>
                            <select name="product_id" class="form-control">
                                <option value="">Selecione um produto...</option>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}" {{ (int) request('product_id', old('product_id')) === $p->id ? 'selected' : '' }}>
                                        {{ $p->name }} {{ $p->sku ? "({$p->sku})" : '' }} — R$ {{ number_format((float) $p->sale_price, 2, ',', '.') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group d-none" id="target-batch-group">
                            <label class="font-weight-bold">Lote Ativo</label>
                            <select name="inventory_batch_id" class="form-control">
                                <option value="">Selecione um lote...</option>
                                @foreach($batches as $b)
                                    <option value="{{ $b->id }}">
                                        {{ $b->product->name ?? 'Produto' }} · Lote {{ $b->batch_number }}
                                        {{ $b->expiration_date ? ' (Val. ' . $b->expiration_date->format('d/m/Y') . ')' : '' }}
                                        — Saldo: {{ $b->quantity_available }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group d-none" id="target-container-group">
                            <label class="font-weight-bold">Recipiente Fracionado</label>
                            <select name="inventory_container_id" class="form-control">
                                <option value="">Selecione um recipiente...</option>
                                @foreach($containers as $c)
                                    <option value="{{ $c->id }}">
                                        {{ $c->identifier ?: ('#' . $c->id) }} — {{ $c->batch->product->name ?? 'Produto' }} (Restante: {{ $c->available_quantity }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-8">
                                <label class="font-weight-bold">Formato / Papel</label>
                                <select name="format" class="form-control">
                                    @foreach($formats as $key => $meta)
                                        <option value="{{ $key }}" {{ request('format', old('format', 'a4_3x7')) === $key ? 'selected' : '' }}>
                                            {{ $meta['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="font-weight-bold">Cópias</label>
                                <input type="number" name="copies" class="form-control" min="1" max="200" value="{{ old('copies', 1) }}" required>
                            </div>
                        </div>

                        <div class="form-row mb-3">
                            <div class="col-sm-6">
                                <div class="custom-control custom-checkbox">
                                    <input type="hidden" name="include_price" value="0">
                                    <input type="checkbox" class="custom-control-input" id="include_price" name="include_price" value="1" checked>
                                    <label class="custom-control-label" for="include_price">Exibir preço vigente (PricingService)</label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="custom-control custom-checkbox">
                                    <input type="hidden" name="include_expiry" value="0">
                                    <input type="checkbox" class="custom-control-input" id="include_expiry" name="include_expiry" value="1" checked>
                                    <label class="custom-control-label" for="include_expiry">Exibir lote / validade</label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap" style="gap: .5rem;">
                            <button type="submit" name="output" value="html" class="btn btn-primary">
                                <i class="fas fa-print mr-1"></i> Gerar Folha para Impressão
                            </button>
                            <button type="submit" name="output" value="pdf" class="btn btn-outline-danger">
                                <i class="fas fa-file-pdf mr-1"></i> Baixar PDF
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card card-outline card-info h-100">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-eye mr-1"></i> Pré-visualização de Etiqueta</h3>
                </div>
                <div class="card-body">
                    @if($previewData)
                        <div class="border rounded p-3 bg-white mx-auto" style="max-width: 340px;">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="font-weight-bold text-dark" style="font-size: 13px; line-height: 1.2;">{{ $previewData['title'] }}</div>
                                    <div class="text-muted" style="font-size: 11px;">{{ $previewData['subtitle'] }}</div>
                                    @if($previewData['include_expiry'] && $previewData['expiry_text'])
                                        <div class="text-danger font-weight-bold" style="font-size: 11px;">Val: {{ $previewData['expiry_text'] }}</div>
                                    @endif
                                    @if($previewData['include_price'])
                                        <div class="text-success font-weight-bold mt-1" style="font-size: 15px;">R$ {{ number_format((float) $previewData['price'], 2, ',', '.') }}</div>
                                    @endif
                                </div>
                                <div>
                                    <img src="{{ $previewData['qr_data_uri'] }}" alt="QR Code" style="width: 64px; height: 64px;">
                                </div>
                            </div>
                            <div class="text-center mt-2">
                                {!! $previewData['barcode_svg'] !!}
                                <div class="small font-weight-bold" style="letter-spacing: 1px;">{{ $previewData['code_value'] }}</div>
                            </div>
                        </div>
                    @else
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-tags fa-3x mb-3 opacity-50"></i>
                            <p class="mb-0">Selecione um produto, lote ou fracionado ao lado e clique em <strong>Gerar Folha para Impressão</strong> ou <strong>Baixar PDF</strong>.</p>
                            <small class="d-block mt-2">Todas as impressões e reimpressões ficam registradas na auditoria abaixo.</small>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-history mr-1"></i> Histórico Imutável de Impressões de Etiquetas</h3>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Operador</th>
                        <th>Tipo</th>
                        <th>Produto</th>
                        <th>Código</th>
                        <th>Formato</th>
                        <th class="text-center">Cópias</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>{{ $log->printed_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $log->user->name ?? '-' }}</td>
                            <td>
                                @if($log->target_type === 'batch')
                                    <span class="badge badge-info">Lote</span>
                                @elseif($log->target_type === 'container')
                                    <span class="badge badge-warning">Fracionado</span>
                                @else
                                    <span class="badge badge-primary">Produto</span>
                                @endif
                            </td>
                            <td>{{ $log->product->name ?? '-' }}</td>
                            <td><code>{{ $log->code_value }}</code></td>
                            <td>{{ $formats[$log->format]['label'] ?? $log->format }}</td>
                            <td class="text-center font-weight-bold">{{ $log->copies }}</td>
                            <td>
                                @if($log->is_reprint)
                                    <span class="badge badge-secondary">Reimpressão</span>
                                @else
                                    <span class="badge badge-success">1ª Emissão</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-3">Nenhuma etiqueta emitida até o momento.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const select = document.getElementById('label-target-type');
    const prodGroup = document.getElementById('target-product-group');
    const batchGroup = document.getElementById('target-batch-group');
    const contGroup = document.getElementById('target-container-group');

    function syncTargetFields() {
        const val = select.value;
        prodGroup.classList.toggle('d-none', val !== 'product');
        batchGroup.classList.toggle('d-none', val !== 'batch');
        contGroup.classList.toggle('d-none', val !== 'container');
    }

    select.addEventListener('change', syncTargetFields);
    syncTargetFields();
})();
</script>
@endpush
