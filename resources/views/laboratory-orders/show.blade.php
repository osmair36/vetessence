@extends('layouts.adminlte', ['title' => 'Solicitação de Exames - ' . $order->order_number])

@section('content')
@php
    $backUrl = safe_return_to($returnTo ?? request('return_to'), route('laboratory-orders.index'), $order->pet_id, 'card-exames');
    $isUrgent = ($order->urgency ?? 'routine') === 'urgent';
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-file-medical-alt mr-1"></i> Solicitação de Exames — {{ $order->order_number }}
                    @if($isUrgent)
                        <span class="badge badge-danger ml-2">URGENTE</span>
                    @endif
                </h3>
                <div class="card-tools">
                    <a href="{{ route('laboratory-orders.print', $order) }}" target="_blank" class="btn btn-primary btn-sm mr-1">
                        <i class="fas fa-print"></i> Imprimir Pedido
                    </a>
                    <a href="{{ route('laboratory-orders.pdf', $order) }}" class="btn btn-outline-danger btn-sm mr-1">
                        <i class="fas fa-file-pdf"></i> Baixar PDF
                    </a>
                    <a href="{{ route('laboratory-orders.edit', [$order, 'return_to' => $returnTo ?? request('return_to')]) }}" class="btn btn-outline-primary btn-sm mr-1">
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
                        <strong>Paciente:</strong>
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
                        <strong>Veterinário(a) Solicitante:</strong>
                        <p>
                            {{ $order->vet->name ?? '-' }}
                            @if($order->vet?->crmv)<br><small class="text-muted">CRMV {{ $order->vet->crmv }}</small>@endif
                        </p>
                    </div>
                    <div class="col-md-3">
                        <strong>Data / Caráter:</strong>
                        <p>
                            {{ $order->order_date?->format('d/m/Y') ?? '-' }}
                            <br>
                            <span class="badge {{ $isUrgent ? 'badge-danger' : 'badge-info' }}">
                                {{ $order->urgency_label }}
                            </span>
                        </p>
                    </div>
                </div>

                @if($order->clinical_indication)
                <div class="mt-2 p-3 bg-light rounded border">
                    <strong>Indicação Clínica / Suspeita Diagnóstica:</strong>
                    <div class="mt-1">{!! nl2br(e($order->clinical_indication)) !!}</div>
                </div>
                @endif

                @if($order->fasting_instructions)
                <div class="mt-2 p-3 rounded border" style="background: #f4faf5; border-color: #b8d4be !important;">
                    <strong class="text-success"><i class="fas fa-info-circle mr-1"></i> Preparo / Orientação de Jejum ao Tutor:</strong>
                    <div class="mt-1">{{ $order->fasting_instructions }}</div>
                </div>
                @endif

                <hr>
                <h5><i class="fas fa-vials mr-1"></i> Exames Solicitados ({{ $order->tests->count() }})</h5>
                @if($order->tests->count() > 0)
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Exame Solicitado</th>
                                <th>Material / Região / Observações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->tests as $i => $test)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><strong>{{ $test->test_name }}</strong> @if($test->test_code)<small class="text-muted">({{ $test->test_code }})</small>@endif</td>
                                <td>{{ $test->observations ?: '—' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-center text-muted">Nenhum exame listado nesta solicitação.</p>
                @endif

                @if($order->notes)
                <div class="mt-3 p-3 bg-light rounded border">
                    <strong>Observações Clínicas / Medicações em Uso:</strong>
                    <div class="mt-1">{!! $order->notes !!}</div>
                </div>
                @endif

                @include('pets.partials._linked_exam_pdfs', [
                    'pet' => $order->pet,
                    'examResult' => $order->examResult,
                    'linkedType' => 'laboratory_order',
                    'linkedId' => $order->id,
                    'defaultLab' => $order->lab_name,
                    'returnUrl' => route('laboratory-orders.show', [$order, 'return_to' => $returnTo ?? request('return_to')]),
                ])
            </div>
        </div>
    </div>
</div>
@endsection
