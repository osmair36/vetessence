@extends('layouts.adminlte', ['title' => 'Registros de Peso e Evolução Ponderal'])

@section('content')
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem;">
                <h3 class="card-title mb-0"><i class="fas fa-weight text-info mr-1"></i> Controle e Evolução de Peso</h3>
                <div class="d-flex flex-wrap align-items-center" style="gap:.5rem;">
                    <form method="GET" action="{{ route('weight-records.index') }}" class="form-inline" style="gap:.4rem;">
                        <select name="pet_id" class="form-control form-control-sm" onchange="this.form.submit()">
                            <option value="">Todos os pacientes (selecione um pet p/ gráfico)...</option>
                            @foreach(($pets ?? []) as $p)
                                <option value="{{ $p->id }}" {{ (isset($pet) && $pet->id === $p->id) ? 'selected' : '' }}>
                                    {{ $p->name }} ({{ $p->species }})
                                </option>
                            @endforeach
                        </select>
                    </form>
                    <button onclick="openCreateModal()" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus mr-1"></i> Novo Registro
                    </button>
                </div>
            </div>
            <div class="card-body">
                @if(isset($pet) && !empty($weightSummary))
                    @if(!empty($weightSummary['alert_message']))
                        <div class="alert {{ $weightSummary['alert_level'] === 'alert' ? 'alert-danger' : 'alert-warning' }} py-2 small">
                            <i class="fas fa-exclamation-circle mr-1"></i> {{ $weightSummary['alert_message'] }}
                        </div>
                    @endif

                    <div class="row mb-3">
                        <div class="col-md-4 col-6 mb-2">
                            <div class="border rounded p-2 bg-light">
                                <div class="small text-muted">Último Peso ({{ $pet->name }})</div>
                                <div class="h5 mb-0 font-weight-bold text-primary">
                                    {{ $weightSummary['latest_weight'] !== null ? number_format($weightSummary['latest_weight'], 3, ',', '.') . ' kg' : '—' }}
                                </div>
                                <small class="text-muted">{{ $weightSummary['latest_date'] ?: '-' }}</small>
                            </div>
                        </div>
                        <div class="col-md-4 col-6 mb-2">
                            <div class="border rounded p-2 bg-light">
                                <div class="small text-muted">Última Variação</div>
                                <div class="h5 mb-0 font-weight-bold {{ ($weightSummary['variation_percent'] ?? 0) < 0 ? 'text-danger' : 'text-success' }}">
                                    @if($weightSummary['variation_kg'] !== null)
                                        {{ $weightSummary['variation_kg'] > 0 ? '+' : '' }}{{ number_format($weightSummary['variation_kg'], 3, ',', '.') }} kg
                                        ({{ $weightSummary['variation_percent'] > 0 ? '+' : '' }}{{ number_format($weightSummary['variation_percent'], 1, ',', '.') }}%)
                                    @else
                                        1ª medição
                                    @endif
                                </div>
                                <small class="text-muted">Indicador informativo (sem diagnóstico automático)</small>
                            </div>
                        </div>
                        <div class="col-md-4 col-12 mb-2">
                            <div class="border rounded p-2 bg-light">
                                <div class="small text-muted">Total de Medições</div>
                                <div class="h5 mb-0 font-weight-bold">{{ $weightSummary['count'] }}</div>
                                <small class="text-muted">Histórico cronológico completo</small>
                            </div>
                        </div>
                    </div>

                    @if($weightSummary['count'] >= 2)
                        <div class="mb-4">
                            <canvas id="weightChart" height="90"></canvas>
                        </div>
                        <hr>
                    @endif
                @endif

                @if($weightRecords->count() > 0)
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-sm">
                        <thead>
                            <tr>
                                <th>Pet</th>
                                <th>Peso (kg)</th>
                                <th>Variação</th>
                                <th>ECC</th>
                                <th>Contexto</th>
                                <th>Data</th>
                                <th>Medido Por</th>
                                <th>Observações</th>
                                <th style="width: 80px;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($weightRecords as $record)
                            <tr>
                                <td>
                                    <a href="{{ route('weight-records.index', ['pet_id' => $record->pet_id]) }}" class="font-weight-bold">
                                        {{ $record->pet->name ?? '-' }}
                                    </a>
                                </td>
                                <td class="font-weight-bold">{{ number_format((float) $record->weight, 3, ',', '.') }} kg</td>
                                <td>
                                    @if($record->variation_kg !== null)
                                        @php
                                            $vBadge = match ($record->alert_level ?? 'normal') {
                                                'alert' => 'badge-danger',
                                                'attention' => 'badge-warning',
                                                default => 'badge-light border',
                                            };
                                        @endphp
                                        <span class="badge {{ $vBadge }}">
                                            {{ $record->variation_kg > 0 ? '+' : '' }}{{ number_format((float) $record->variation_kg, 3, ',', '.') }} kg
                                            ({{ $record->variation_percent > 0 ? '+' : '' }}{{ number_format((float) $record->variation_percent, 1, ',', '.') }}%)
                                        </span>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                                <td>{{ $record->bcs ?? '-' }}</td>
                                <td><span class="badge badge-info">{{ $record->contextLabel() }}</span></td>
                                <td data-order="{{ $record->measurement_date->format('Y-m-d') }}">{{ $record->measurement_date->format('d/m/Y') }}</td>
                                <td>{{ $record->measuredBy->name ?? '-' }}</td>
                                <td class="text-truncate" style="max-width: 160px;">{{ $record->notes ?? '-' }}</td>
                                <td>
                                    <button onclick="openEditModal({{ $record->id }})" class="btn btn-action btn-primary" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="{{ route('weight-records.destroy', $record) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" data-confirm="Tem certeza?" class="btn btn-action btn-danger" title="Excluir">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-center text-muted my-3">Nenhum registro de peso encontrado.</p>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- WeightRecord Modal -->
<div class="modal fade" id="weightRecordModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="weightRecordModalTitle">Novo Registro de Peso</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('weight-record-form', key('weight-record-form'))
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if(isset($pet) && !empty($weightSummary) && $weightSummary['count'] >= 2)
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var canvas = document.getElementById('weightChart');
    if (!canvas) return;
    var series = @json($weightSummary['series']);
    new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
            labels: series.map(function(r) { return r.label; }),
            datasets: [{
                label: 'Peso (kg)',
                data: series.map(function(r) { return r.weight; }),
                borderColor: '#1e6b4a',
                backgroundColor: 'rgba(30, 107, 74, 0.12)',
                tension: 0.25,
                fill: true,
                pointRadius: 4
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            var row = series[ctx.dataIndex];
                            var extra = row && row.variation_percent !== null ? ' (' + (row.variation_percent > 0 ? '+' : '') + row.variation_percent + '%)' : '';
                            return ctx.parsed.y + ' kg' + extra + ' · ' + (row ? row.context : '');
                        }
                    }
                }
            },
            scales: {
                y: { beginAtZero: false, title: { display: true, text: 'Peso (kg)' } }
            }
        }
    });
});
</script>
@endif
<script>
    document.addEventListener('livewire:initialized', function() {
        Livewire.on('close-modal', function() { $('#weightRecordModal').modal('hide'); });
        Livewire.on('weight-record-saved', function() { location.reload(); });
    });
    function openCreateModal() {
        if (typeof Livewire === 'undefined') return setTimeout(openCreateModal, 100);
        Livewire.dispatch('resetForm');
        document.getElementById('weightRecordModalTitle').textContent = 'Novo Registro de Peso';
        $('#weightRecordModal').modal('show');
    }
    function openEditModal(id) {
        if (typeof Livewire === 'undefined') return setTimeout(function() { openEditModal(id); }, 100);
        Livewire.dispatch('editWeightRecord', { id: id });
        document.getElementById('weightRecordModalTitle').textContent = 'Editar Registro de Peso';
        $('#weightRecordModal').modal('show');
    }
</script>
@endpush
