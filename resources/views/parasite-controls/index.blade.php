@extends('layouts.adminlte', ['title' => 'Controle Parasitário'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-shield-virus mr-1"></i> Controle Parasitário</h3>
        <div class="card-tools">
            <a href="{{ route('parasite-controls.report.print', request()->all()) }}" target="_blank" class="btn btn-outline-secondary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir Relatório
            </a>
            <a href="{{ route('parasite-controls.report.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm mr-1">
                <i class="fas fa-file-pdf"></i> Baixar PDF
            </a>
            <a href="{{ route('parasite-controls.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Nova Aplicação / Programação
            </a>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" class="row mb-3">
            <div class="col-md-4">
                <select name="pet_id" class="form-control form-control-sm">
                    <option value="">Todos os animais</option>
                    @foreach($pets as $pet)
                        <option value="{{ $pet->id }}" {{ request('pet_id') == $pet->id ? 'selected' : '' }}>{{ $pet->name }} - {{ $pet->tutors->first()->name ?? 'Sem tutor' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="type" class="form-control form-control-sm">
                    <option value="">Todos os tipos</option>
                    <option value="flea" {{ request('type') == 'flea' ? 'selected' : '' }}>Pulga</option>
                    <option value="tick" {{ request('type') == 'tick' ? 'selected' : '' }}>Carrapato</option>
                    <option value="heartworm" {{ request('type') == 'heartworm' ? 'selected' : '' }}>Verme do Coração</option>
                    <option value="intestinal" {{ request('type') == 'intestinal' ? 'selected' : '' }}>Vermífugo</option>
                    <option value="combination" {{ request('type') == 'combination' ? 'selected' : '' }}>Combinado</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-control form-control-sm">
                    <option value="">Todos os status</option>
                    <option value="applied" {{ request('status') == 'applied' ? 'selected' : '' }}>Realizadas</option>
                    <option value="scheduled" {{ request('status') == 'scheduled' ? 'selected' : '' }}>Planejadas (futuras)</option>
                    <option value="overdue" {{ request('status') == 'overdue' ? 'selected' : '' }}>Atrasadas</option>
                    <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Canceladas</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-default btn-sm btn-block"><i class="fas fa-filter"></i> Filtrar</button>
            </div>
        </form>

        @if($controls->count() > 0)
        @php
            $typeLabels = ['flea' => 'Pulga', 'tick' => 'Carrapato', 'heartworm' => 'Verme do Coração', 'intestinal' => 'Vermífugo', 'combination' => 'Combinado'];
        @endphp
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Animal</th>
                    <th>Produto</th>
                    <th>Tipo</th>
                    <th>Status</th>
                    <th>Aplicação / Prevista</th>
                    <th>Próxima Dose</th>
                    <th>Veterinário</th>
                    <th style="width: 140px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($controls as $c)
                @php
                    $st = $c->status ?? 'applied';
                    $displayDate = $c->application_date ?? $c->scheduled_date;
                    $isLate = ($st === 'scheduled' && $c->scheduled_date && $c->scheduled_date->isPast())
                        || ($st === 'applied' && $c->next_due_date && $c->next_due_date->isPast());
                @endphp
                <tr>
                    <td>
                        @if($c->pet)
                            <a href="{{ route('pets.show', $c->pet) }}"><strong>{{ $c->pet->name }}</strong></a>
                        @else - @endif
                    </td>
                    <td>
                        <strong>{{ $c->product_name }}</strong>
                        @if($c->sequence_number && $c->sequence_total)
                            <span class="badge badge-light border ml-1">{{ $c->sequence_number }}/{{ $c->sequence_total }}</span>
                        @endif
                    </td>
                    <td>{{ $typeLabels[$c->type] ?? $c->type }}</td>
                    <td>
                        @if($st === 'scheduled')
                            <span class="badge badge-{{ $isLate ? 'danger' : 'info' }}">{{ $isLate ? 'Planejada (Atrasada)' : 'Planejada' }}</span>
                        @elseif($st === 'cancelled')
                            <span class="badge badge-secondary">Cancelada</span>
                        @else
                            <span class="badge badge-success">Realizada</span>
                        @endif
                    </td>
                    <td data-order="{{ $displayDate ? $displayDate->format('Y-m-d') : '' }}">
                        @if($c->application_date)
                            {{ $c->application_date->format('d/m/Y') }}
                        @elseif($c->scheduled_date)
                            <span class="text-info"><i class="far fa-calendar-alt mr-1"></i>{{ $c->scheduled_date->format('d/m/Y') }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td data-order="{{ $c->next_due_date ? $c->next_due_date->format('Y-m-d') : '' }}">
                        {{ $c->next_due_date ? $c->next_due_date->format('d/m/Y') : '-' }}
                    </td>
                    <td>{{ $c->vet->name ?? '-' }}</td>
                    <td>
                        <a href="{{ route('parasite-controls.show', $c) }}" class="btn btn-action btn-info" title="Detalhes / Gerenciar Série"><i class="fas fa-eye"></i></a>
                        @if($c->pet)
                            <a href="{{ route('pets.parasite-controls.print', $c->pet) }}" target="_blank" class="btn btn-action btn-secondary" title="Histórico do Pet"><i class="fas fa-print"></i></a>
                        @endif
                        <a href="{{ route('parasite-controls.edit', $c) }}" class="btn btn-action btn-primary" title="Editar"><i class="fas fa-edit"></i></a>
                        <form action="{{ route('parasite-controls.destroy', $c) }}" method="POST" class="d-inline" onsubmit="return confirm('Excluir este controle parasitário?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-action btn-danger" title="Excluir"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-center text-muted mb-0 py-4">Nenhum registro encontrado.</p>
        @endif
    </div>
</div>
@endsection
