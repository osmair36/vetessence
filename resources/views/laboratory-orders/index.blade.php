@extends('layouts.adminlte', ['title' => 'Solicitações de Exames'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-file-medical-alt mr-1"></i> Solicitações de Exames (Impressão e Entrega em Mãos)</h3>
        <div class="card-tools">
            <a href="{{ route('laboratory-orders.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Nova Solicitação de Exames
            </a>
        </div>
    </div>
    <div class="card-body">
        @if($orders->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nº Pedido</th>
                    <th>Paciente / Tutor</th>
                    <th>Veterinário(a)</th>
                    <th>Exames Solicitados</th>
                    <th>Data</th>
                    <th>Caráter</th>
                    <th style="width: 165px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($orders as $order)
                <tr>
                    <td><strong>{{ $order->order_number }}</strong></td>
                    <td>
                        @if($order->pet)
                            <a href="{{ route('pets.show', $order->pet) }}" class="font-weight-bold">{{ $order->pet->name }}</a>
                            @if($order->pet->tutors->first())
                                <br><small class="text-muted">{{ $order->pet->tutors->first()->name }}</small>
                            @endif
                        @else
                            -
                        @endif
                    </td>
                    <td>
                        {{ $order->vet->name ?? '-' }}
                        @if($order->vet?->crmv)
                            <br><small class="text-muted">CRMV {{ $order->vet->crmv }}</small>
                        @endif
                    </td>
                    <td>
                        @if($order->tests->count() > 0)
                            {{ $order->tests->take(3)->pluck('test_name')->join(', ') }}
                            @if($order->tests->count() > 3)
                                <span class="badge badge-light border">+{{ $order->tests->count() - 3 }}</span>
                            @endif
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                    <td data-order="{{ $order->order_date?->format('Y-m-d') }}">{{ $order->order_date?->format('d/m/Y') ?? '-' }}</td>
                    <td>
                        <span class="badge {{ ($order->urgency ?? 'routine') === 'urgent' ? 'badge-danger' : 'badge-info' }}">
                            {{ $order->urgency_label }}
                        </span>
                    </td>
                    <td>
                        <a href="{{ route('laboratory-orders.print', $order) }}" target="_blank" class="btn btn-action btn-success" title="Imprimir Pedido">
                            <i class="fas fa-print"></i>
                        </a>
                        <a href="{{ route('laboratory-orders.pdf', $order) }}" class="btn btn-action btn-danger" title="Baixar PDF">
                            <i class="fas fa-file-pdf"></i>
                        </a>
                        <a href="{{ route('laboratory-orders.show', $order) }}" class="btn btn-action btn-info" title="Visualizar">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('laboratory-orders.edit', $order) }}" class="btn btn-action btn-primary" title="Editar">
                            <i class="fas fa-edit"></i>
                        </a>
                        <form action="{{ route('laboratory-orders.destroy', $order) }}" method="POST" class="d-inline" onsubmit="return confirm('Excluir esta solicitação de exames?');">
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
        @else
        <div class="text-center py-4 text-muted">
            <i class="fas fa-file-medical-alt fa-2x mb-2 opacity-50"></i>
            <p class="mb-2">Nenhuma solicitação de exames emitida até o momento.</p>
            <a href="{{ route('laboratory-orders.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus mr-1"></i> Emitir Primeira Solicitação
            </a>
        </div>
        @endif
    </div>
</div>
@endsection
