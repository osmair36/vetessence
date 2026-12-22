@extends('layouts.adminlte', ['title' => 'Inventário Físico de Estoque'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: .5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-clipboard-check text-primary mr-1"></i> Inventário Físico e Conferência
            </h4>
            <small class="text-muted">Sessões de contagem total, parcial ou por categoria com leitura por scanner, apuração de divergências e aprovação segregada.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap: .5rem;">
            @can('scanner.use')
                <a href="{{ route('scanner.index') }}" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-qrcode mr-1"></i> Scanner
                </a>
            @endcan
            @can('labels.print')
                <a href="{{ route('labels.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-barcode mr-1"></i> Etiquetas
                </a>
            @endcan
        </div>
    </div>

    @can('inventory-counts.create')
    <div class="card card-outline card-primary mb-3">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Iniciar Nova Sessão de Inventário</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('inventory-counts.store') }}" class="form-row align-items-end">
                @csrf
                <div class="form-group col-md-3">
                    <label class="font-weight-bold">Escopo da Contagem</label>
                    <select name="scope" id="inv-scope" class="form-control">
                        <option value="partial">Parcial / Rotativo (itens bipados/selecionados)</option>
                        <option value="category">Por Categoria de Produto</option>
                        <option value="full">Inventário Completo (todos os produtos ativos)</option>
                    </select>
                </div>
                <div class="form-group col-md-3 d-none" id="inv-category-wrap">
                    <label class="font-weight-bold">Categoria</label>
                    <select name="category_id" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label class="font-weight-bold">Observações / Motivo</label>
                    <input type="text" name="notes" class="form-control" placeholder="Ex.: Conferência semanal farmácia / rações" maxlength="500">
                </div>
                <div class="form-group col-md-2">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-play mr-1"></i> Iniciar
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-list mr-1"></i> Sessões de Inventário</h3>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-hover table-striped mb-0">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Escopo</th>
                        <th>Status</th>
                        <th class="text-center">Itens</th>
                        <th>Iniciado por</th>
                        <th>Aprovado por</th>
                        <th>Início</th>
                        <th class="text-right">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($counts as $count)
                        <tr>
                            <td class="font-weight-bold"><code>{{ $count->count_number }}</code></td>
                            <td>
                                @if($count->scope === 'full')
                                    Completo
                                @elseif($count->scope === 'category')
                                    Categoria: {{ $count->category->name ?? '-' }}
                                @else
                                    Parcial / Rotativo
                                @endif
                            </td>
                            <td>
                                @php
                                    $badge = match ($count->status) {
                                        'in_progress' => 'badge-warning',
                                        'awaiting_approval' => 'badge-info',
                                        'approved' => 'badge-success',
                                        default => 'badge-secondary',
                                    };
                                @endphp
                                <span class="badge {{ $badge }}">{{ $count->statusLabel() }}</span>
                            </td>
                            <td class="text-center">{{ $count->items_count }}</td>
                            <td>{{ $count->starter->name ?? '-' }}</td>
                            <td>{{ $count->approver->name ?? '-' }}</td>
                            <td>{{ $count->started_at?->format('d/m/Y H:i') }}</td>
                            <td class="text-right">
                                <a href="{{ route('inventory-counts.show', $count) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-folder-open mr-1"></i> Abrir
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Nenhuma sessão de inventário registrada.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($counts->hasPages())
            <div class="card-footer">{{ $counts->links() }}</div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const scope = document.getElementById('inv-scope');
    const catWrap = document.getElementById('inv-category-wrap');
    if (!scope || !catWrap) return;
    function toggleCat() {
        catWrap.classList.toggle('d-none', scope.value !== 'category');
    }
    scope.addEventListener('change', toggleCat);
    toggleCat();
})();
</script>
@endpush
