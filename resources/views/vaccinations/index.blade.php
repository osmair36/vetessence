@extends('layouts.adminlte', ['title' => 'Vacinas, Vermífugos e Antiparasitários'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-syringe mr-1"></i> Vacinas, Vermífugos e Antiparasitários ({{ $vaccinations->total() }})
        </h3>
        <div class="card-tools">
            <a href="{{ route('vaccinations.report.print', request()->all()) }}" target="_blank" class="btn btn-outline-secondary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir Relatório
            </a>
            <a href="{{ route('vaccinations.report.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm mr-1">
                <i class="fas fa-file-pdf"></i> Baixar PDF
            </a>
            <a href="{{ route('vaccinations.create', array_filter(['pet_id' => request('pet_id'), 'record_type' => request('record_type')])) }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Novo Registro
            </a>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('vaccinations.index') }}" class="mb-3">
            <div class="row">
                <div class="col-md-3 mb-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Buscar produto, princípio ativo, lote ou pet..." value="{{ request('search') }}">
                </div>
                <div class="col-md-2 mb-2">
                    <select name="record_type" class="form-control form-control-sm">
                        <option value="">Todas classificações</option>
                        <option value="vaccine" {{ request('record_type') === 'vaccine' ? 'selected' : '' }}>Vacina</option>
                        <option value="dewormer" {{ request('record_type') === 'dewormer' ? 'selected' : '' }}>Vermífugo</option>
                        <option value="antiparasitic" {{ request('record_type') === 'antiparasitic' ? 'selected' : '' }}>Antiparasitário</option>
                        <option value="medication" {{ request('record_type') === 'medication' ? 'selected' : '' }}>Medicamento / Aplicação</option>
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="status" class="form-control form-control-sm">
                        <option value="">Todas situações</option>
                        <option value="applied" {{ request('status') === 'applied' ? 'selected' : '' }}>Realizadas</option>
                        <option value="avisado" {{ request('status') === 'avisado' ? 'selected' : '' }}>Avisados</option>
                        <option value="scheduled" {{ request('status') === 'scheduled' ? 'selected' : '' }}>Planejadas (futuras)</option>
                        <option value="overdue" {{ request('status') === 'overdue' ? 'selected' : '' }}>Atrasadas</option>
                        <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Canceladas</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <select name="pet_id" class="form-control form-control-sm tom-select" data-max-options="80" data-placeholder="Filtrar por animal...">
                        <option value="">Todos os animais</option>
                        @foreach(($pets ?? []) as $p)
                            <option value="{{ $p->id }}" {{ (string) request('pet_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="product_id" class="form-control form-control-sm tom-select" data-max-options="80" data-placeholder="Filtrar por produto...">
                        <option value="">Todos produtos</option>
                        @foreach(($products ?? []) as $prod)
                            <option value="{{ $prod->id }}" {{ (string) request('product_id') === (string) $prod->id ? 'selected' : '' }}>{{ $prod->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row align-items-center">
                <div class="col-md-3 mb-2">
                    <div class="input-group input-group-sm">
                        <div class="input-group-prepend"><span class="input-group-text">De</span></div>
                        <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                    </div>
                </div>
                <div class="col-md-3 mb-2">
                    <div class="input-group input-group-sm">
                        <div class="input-group-prepend"><span class="input-group-text">Até</span></div>
                        <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                    </div>
                </div>
                <div class="col-md-6 mb-2 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary btn-sm mr-1"><i class="fas fa-search mr-1"></i> Filtrar</button>
                    @if(request()->hasAny(['search', 'record_type', 'status', 'pet_id', 'product_id', 'date_from', 'date_to']))
                        <a href="{{ route('vaccinations.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-times mr-1"></i> Limpar</a>
                    @endif
                </div>
            </div>
        </form>

        @if($vaccinations->count() > 0)
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-sm">
                <thead>
                    <tr>
                        <th>Pet</th>
                        <th>Classificação</th>
                        <th>Item / Produto</th>
                        <th>Situação</th>
                        <th>Aplicação / Prevista</th>
                        <th>Próxima Dose</th>
                        <th>Lote / Lab.</th>
                        <th>Veterinário</th>
                        <th style="width: 190px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($vaccinations as $vac)
                    @php
                        $st = $vac->status ?? 'applied';
                        $effectiveStatus = $vac->effective_manual_status;
                        $displayDate = $vac->date ?? $vac->scheduled_date;
                    @endphp
                    <tr>
                        <td class="align-middle">
                            @if($vac->pet)
                                <a href="{{ route('pets.show', $vac->pet) }}"><strong>{{ $vac->pet->name }}</strong></a>
                            @else
                                <strong>-</strong>
                            @endif
                        </td>
                        <td class="align-middle">
                            <span class="badge badge-{{ $vac->record_type_badge }}">{{ $vac->record_type_label }}</span>
                            @if($vac->parasite_subtype_label && !$vac->is_vaccine)
                                <br><small class="text-muted">{{ $vac->parasite_subtype_label }}</small>
                            @endif
                        </td>
                        <td class="align-middle">
                            <strong>{{ $vac->vaccine }}</strong>
                            @if($vac->sequence_number && $vac->sequence_total)
                                <span class="badge badge-light border ml-1">{{ $vac->sequence_number }}/{{ $vac->sequence_total }}</span>
                            @endif
                            @if($vac->active_ingredient)
                                <br><small class="text-muted">{{ $vac->active_ingredient }}</small>
                            @endif
                            @if($vac->dose)
                                <br><small class="text-muted">Dose: {{ $vac->dose }}</small>
                            @endif
                        </td>
                        <td class="align-middle">
                            <span class="badge badge-{{ $vac->status_badge }}">{{ $vac->status_label }}</span>
                            @if($vac->is_overdue && $effectiveStatus !== 'atrasada')
                                <br><span class="badge badge-danger mt-1">Reforço Atrasado</span>
                            @endif
                            <form action="{{ route('vaccinations.update-status', $vac) }}" method="POST" class="mt-1">
                                @csrf
                                @method('PATCH')
                                <select name="manual_status" class="form-control form-control-sm py-0 px-1" style="height: 24px; font-size: 11px; min-width: 96px;" onchange="this.form.submit()" aria-label="Alterar situação">
                                    @foreach(\App\Models\Vaccination::MANUAL_STATUS_OPTIONS as $stKey => $stLabel)
                                        <option value="{{ $stKey }}" {{ $effectiveStatus === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                    @endforeach
                                </select>
                            </form>
                        </td>
                        <td class="align-middle" data-order="{{ $displayDate ? $displayDate->format('Y-m-d') : '' }}">
                            @if($vac->date)
                                {{ $vac->date->format('d/m/Y') }}
                            @elseif($vac->scheduled_date)
                                <span class="text-info"><i class="far fa-calendar-alt mr-1"></i>{{ $vac->scheduled_date->format('d/m/Y') }}</span>
                            @else
                                -
                            @endif
                        </td>
                        <td class="align-middle" data-order="{{ $vac->next_date ? $vac->next_date->format('Y-m-d') : '' }}">
                            {{ $vac->next_date ? $vac->next_date->format('d/m/Y') : '-' }}
                        </td>
                        <td class="align-middle">
                            {{ $vac->batch ?? $vac->lot ?? '-' }}
                            @if($vac->laboratory)
                                <br><small class="text-muted">{{ $vac->laboratory }}</small>
                            @endif
                        </td>
                        <td class="align-middle">{{ $vac->vet->name ?? '-' }}</td>
                        <td class="align-middle text-nowrap">
                            <a href="{{ route('vaccinations.show', $vac) }}" class="btn btn-action btn-info" title="Detalhes / Gerenciar">
                                <i class="fas fa-eye"></i>
                            </a>
                            @if($vac->pet)
                                @if($vac->is_vaccine)
                                <a href="{{ route('pets.vaccinations.card.print', $vac->pet) }}" target="_blank" class="btn btn-action btn-secondary" title="Carteira de Vacinação (somente vacinas)">
                                    <i class="fas fa-id-card"></i>
                                </a>
                                <a href="{{ route('vaccinations.certificate', $vac->pet) }}" class="btn btn-action btn-warning" title="Certificado de Vacinação PDF">
                                    <i class="fas fa-certificate"></i>
                                </a>
                                @else
                                <a href="{{ route('pets.preventive.print', $vac->pet) }}" target="_blank" class="btn btn-action btn-secondary" title="Histórico Preventivo do Pet">
                                    <i class="fas fa-print"></i>
                                </a>
                                @endif
                            @endif
                            <a href="{{ route('vaccinations.edit', $vac) }}" class="btn btn-action btn-primary" title="Editar">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form action="{{ route('vaccinations.destroy', $vac) }}" method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja excluir este registro de {{ addslashes($vac->vaccine) }}? Esta ação não pode ser desfeita.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-action btn-danger" title="Excluir">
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
        <p class="text-center text-muted mb-0 py-4">Nenhum registro encontrado para os filtros informados.</p>
        @endif
    </div>
    @if($vaccinations->hasPages())
    <div class="card-footer clearfix">
        {{ $vaccinations->withQueryString()->links() }}
    </div>
    @endif
</div>
@endsection
