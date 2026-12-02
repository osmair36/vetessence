@extends('layouts.adminlte', ['title' => 'Solicitação de Exames - ' . $order->order_number])

@section('content')
@php
    $backUrl = safe_return_to($returnTo ?? request('return_to'), route('laboratory-orders.index'), $order->pet_id);
    $hasAnyResult = $order->tests->contains(fn($t) => !empty($t->result));
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-flask mr-1"></i> Solicitação de Exames - {{ $order->order_number }}</h3>
                <div class="card-tools">
                    <a href="{{ route('laboratory-orders.print', $order) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                        <i class="fas fa-print"></i> Imprimir Solicitação
                    </a>
                    <a href="{{ route('laboratory-orders.pdf', $order) }}" class="btn btn-outline-danger btn-sm mr-1">
                        <i class="fas fa-file-pdf"></i> Baixar PDF
                    </a>
                    <a href="{{ route('laboratory-orders.edit', $order) }}" class="btn btn-primary btn-sm mr-1">
                        <i class="fas fa-edit"></i> Editar
                    </a>
                    <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                        <i class="fas fa-arrow-left"></i> Voltar
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <strong>Animal:</strong>
                        <p>
                            @if($order->pet)
                                <a href="{{ route('pets.show', $order->pet) }}">{{ $order->pet->name }}</a>
                                <br><small class="text-muted">{{ ucfirst($order->pet->species ?? '-') }} • {{ $order->pet->breed ?? 'SRD' }} @if($order->pet->age)• {{ $order->pet->age }}@endif</small>
                            @else - @endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <strong>Tutor:</strong>
                        <p>
                            {{ $order->pet?->tutors->pluck('name')->join(', ') ?: '-' }}
                            @if($order->pet?->tutors->first()?->phone)
                                <br><small class="text-muted">{{ $order->pet->tutors->first()->phone }}</small>
                            @endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <strong>Veterinário Solicitante:</strong>
                        <p>
                            {{ $order->vet->name ?? '-' }}
                            @if($order->vet?->crmv)<br><small class="text-muted">CRMV {{ $order->vet->crmv }}</small>@endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <strong>Status:</strong>
                        <p>
                            @php
                                $statusLabels = ['requested' => 'Solicitado', 'collected' => 'Coletado', 'in_analysis' => 'Em Análise', 'completed' => 'Concluído', 'ready' => 'Concluído', 'cancelled' => 'Cancelado'];
                                $statusColors = ['requested' => 'primary', 'collected' => 'info', 'in_analysis' => 'warning', 'completed' => 'success', 'ready' => 'success', 'cancelled' => 'danger'];
                            @endphp
                            <span class="badge badge-{{ $statusColors[$order->status] ?? 'secondary' }}">
                                {{ $statusLabels[$order->status] ?? $order->status }}
                            </span>
                        </p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4"><strong>Data da Solicitação:</strong> <p>{{ $order->order_date?->format('d/m/Y') ?? '-' }}</p></div>
                    <div class="col-md-4"><strong>Laboratório de Destino:</strong> <p>{{ $order->lab_name ?: 'A critério do tutor / laboratório externo' }}</p></div>
                    @if($order->result_date)
                    <div class="col-md-4"><strong>Data do Retorno:</strong> <p>{{ $order->result_date->format('d/m/Y') }}</p></div>
                    @endif
                </div>

                @if($order->notes)
                <div class="mt-2 p-3 bg-light rounded border">
                    <strong>Observações Clínicas:</strong>
                    <div class="mt-1">{!! $order->notes !!}</div>
                </div>
                @endif

                <hr>
                <h5>Exames Solicitados</h5>
                @if($order->tests->count() > 0)
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Exame Solicitado</th>
                                @if($hasAnyResult)
                                    <th>Resultado</th>
                                    <th>Referência / Unidade</th>
                                @endif
                                <th>Observações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->tests as $i => $test)
                            <tr class="{{ $test->is_abnormal ? 'table-danger' : '' }}">
                                <td>{{ $i + 1 }}</td>
                                <td><strong>{{ $test->test_name }}</strong> @if($test->test_code)<small class="text-muted">({{ $test->test_code }})</small>@endif</td>
                                @if($hasAnyResult)
                                    <td class="font-weight-bold {{ $test->is_abnormal ? 'text-danger' : '' }}">{{ $test->result ?? '-' }}</td>
                                    <td>{{ trim(($test->reference_range ?? '') . ' ' . ($test->unit ?? '')) ?: '-' }}</td>
                                @endif
                                <td>{{ $test->observations ?? '-' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-center text-muted">Nenhum exame listado nesta solicitação.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
