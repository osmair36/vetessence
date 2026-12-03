@extends('layouts.adminlte', ['title' => 'Assinatura - ' . ($petShopSubscription->pet->name ?? '')])

@section('content')
@php
    $normServices = $petShopSubscription->package?->normalized_services ?? [];
    $statusLabels = [
        'scheduled' => ['label' => 'Agendado', 'badge' => 'primary'],
        'checked_in' => ['label' => 'Chegou', 'badge' => 'info'],
        'in_progress' => ['label' => 'Em Atendimento', 'badge' => 'warning'],
        'completed' => ['label' => 'Pronto', 'badge' => 'success'],
        'delivered' => ['label' => 'Entregue', 'badge' => 'success'],
        'cancelled' => ['label' => 'Cancelado', 'badge' => 'secondary'],
    ];
@endphp
<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-cut mr-1"></i> {{ $petShopSubscription->pet->name }} — {{ $petShopSubscription->package->name }}</h3>
                <div class="card-tools">
                    <a href="{{ route('grooming-board.index') }}" class="btn btn-outline-info btn-sm mr-1">
                        <i class="fas fa-calendar-alt"></i> Agenda Banho & Tosa
                    </a>
                    <a href="{{ route('vaccination-center.index', ['tab' => 'banho_tosa']) }}" class="btn btn-outline-success btn-sm mr-1">
                        <i class="fab fa-whatsapp"></i> Lembretes WhatsApp
                    </a>
                    <a href="{{ route('pet-shop-subscriptions.print', $petShopSubscription) }}" target="_blank" class="btn btn-secondary btn-sm mr-1">
                        <i class="fas fa-print"></i> Imprimir
                    </a>
                    <a href="{{ route('pet-shop-subscriptions.pdf', $petShopSubscription) }}" class="btn btn-danger btn-sm mr-1">
                        <i class="fas fa-file-pdf"></i> PDF
                    </a>
                    <a href="{{ route('pet-shop-subscriptions.index') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left"></i> Voltar</a>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="info-box bg-info">
                            <span class="info-box-icon"><i class="fas fa-box"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Sessões Restantes</span>
                                <span class="info-box-number">{{ $petShopSubscription->remaining_uses }}/{{ $petShopSubscription->total_uses }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="info-box bg-success">
                            <span class="info-box-icon"><i class="fas fa-dollar-sign"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Economia Total</span>
                                <span class="info-box-number">R$ {{ number_format($petShopSubscription->total_savings, 2, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="info-box bg-warning">
                            <span class="info-box-icon"><i class="fas fa-calendar"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Validade</span>
                                <span class="info-box-number">{{ $petShopSubscription->end_date?->format('d/m/Y') ?? 'Indeterminado' }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="info-box bg-{{ $petShopSubscription->status === 'active' ? 'primary' : 'secondary' }}">
                            <span class="info-box-icon"><i class="fas fa-tag"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Status</span>
                                <span class="info-box-number">{{ ucfirst($petShopSubscription->status) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Agendamento integrado à Agenda Banho & Tosa + Lembretes WhatsApp --}}
                @if($petShopSubscription->status === 'active' && $petShopSubscription->remaining_uses > 0)
                <div class="card border-primary mt-2 mb-3">
                    <div class="card-header bg-light py-2">
                        <strong><i class="fas fa-calendar-plus text-primary mr-1"></i> Agendar Horários de Banho e Tosa deste Pacote (com Lembretes Automáticos)</strong>
                    </div>
                    <div class="card-body py-2">
                        <form action="{{ route('pet-shop-subscriptions.schedule-sessions', $petShopSubscription) }}" method="POST">
                            @csrf
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Data do 1º Banho *</label>
                                        <input type="date" name="start_date" class="form-control form-control-sm" value="{{ old('start_date', date('Y-m-d')) }}" min="{{ date('Y-m-d') }}" required>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Horário *</label>
                                        <input type="time" name="time" class="form-control form-control-sm" value="{{ old('time', $petShopSubscription->preferred_time ?: '09:00') }}" required>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Sessões a agendar *</label>
                                        <input type="number" name="sessions_count" min="1" max="{{ $petShopSubscription->remaining_uses }}" class="form-control form-control-sm" value="{{ old('sessions_count', $petShopSubscription->remaining_uses) }}" required>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Frequência *</label>
                                        <select name="frequency" class="form-control form-control-sm">
                                            <option value="weekly" {{ ($petShopSubscription->recurrence_rule ?? 'weekly') === 'weekly' ? 'selected' : '' }}>Semanal (7 dias)</option>
                                            <option value="biweekly" {{ ($petShopSubscription->recurrence_rule ?? '') === 'biweekly' ? 'selected' : '' }}>Quinzenal (14 dias)</option>
                                            <option value="monthly" {{ ($petShopSubscription->recurrence_rule ?? '') === 'monthly' ? 'selected' : '' }}>Mensal</option>
                                            <option value="single">Apenas 1 horário</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-2">
                                        <label class="small mb-1">Profissional / Banhista</label>
                                        <select name="groomer_id" class="form-control form-control-sm">
                                            <option value="">Qualquer profissional</option>
                                            @foreach(($groomers ?? []) as $g)
                                                <option value="{{ $g->id }}" {{ ($petShopSubscription->groomer_id ?? '') == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row align-items-end">
                                <div class="col-md-9">
                                    <div class="form-group mb-1">
                                        <label class="small mb-1">Observações (tosa, shampoo, cuidados)</label>
                                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Ex: Tosa higiênica, shampoo hipoalergênico">
                                    </div>
                                </div>
                                <div class="col-md-3 mb-1">
                                    <button type="submit" class="btn btn-primary btn-sm btn-block">
                                        <i class="fas fa-calendar-check mr-1"></i> Agendar Horários
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted"><i class="fab fa-whatsapp text-success mr-1"></i> Os horários criados aparecem automaticamente na <strong>Agenda Banho & Tosa</strong> e na <strong>Central de Lembretes WhatsApp</strong> (1 dia antes e no dia).</small>
                        </form>
                    </div>
                </div>
                @endif

                {{-- Horários Agendados na Agenda --}}
                <h5 class="mt-3"><i class="fas fa-calendar-alt mr-1 text-primary"></i> Horários de Banho e Tosa Agendados ({{ $scheduledAppointments->count() }})</h5>
                @if($scheduledAppointments->count() > 0)
                <table class="table table-bordered table-sm mb-4">
                    <thead>
                        <tr>
                            <th>Sessão</th>
                            <th>Data</th>
                            <th>Horário</th>
                            <th>Profissional</th>
                            <th>Status</th>
                            <th style="width: 120px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($scheduledAppointments as $apt)
                        @php
                            $stInfo = $statusLabels[$apt->status] ?? ['label' => $apt->status, 'badge' => 'secondary'];
                            $timeStr = $apt->time instanceof \Carbon\Carbon ? $apt->time->format('H:i') : substr((string) $apt->time, 0, 5);
                        @endphp
                        <tr>
                            <td><strong>{{ $apt->package_session_number ? "Sessão {$apt->package_session_number}/{$petShopSubscription->total_uses}" : '-' }}</strong></td>
                            <td>{{ $apt->date?->format('d/m/Y') }}</td>
                            <td>{{ $timeStr }}</td>
                            <td>{{ $apt->groomer?->name ?? '-' }}</td>
                            <td><span class="badge badge-{{ $stInfo['badge'] }}">{{ $stInfo['label'] }}</span></td>
                            <td>
                                @php $subTutor = $petShopSubscription->pet?->tutors?->first(); @endphp
                                @if($subTutor && !in_array($apt->status, ['cancelled', 'delivered'], true))
                                    <button type="button" onclick="openGroomingWhatsAppModal({{ $apt->id }}, {{ $subTutor->id }})" class="btn btn-xs btn-success" title="Enviar Lembrete WhatsApp"><i class="fab fa-whatsapp"></i></button>
                                @endif
                                <a href="{{ route('grooming-board.index', ['date' => $apt->date?->format('Y-m-d')]) }}" class="btn btn-xs btn-info" title="Ver no Quadro"><i class="fas fa-columns"></i></a>
                                <a href="{{ route('appointments.edit', $apt) }}" class="btn btn-xs btn-primary" title="Reagendar / Cancelar"><i class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                @else
                <p class="text-muted small mb-4">Nenhum horário de Banho e Tosa agendado para este pacote ainda.</p>
                @endif

                @if($petShopSubscription->status === 'active' && $petShopSubscription->remaining_uses > 0 && count($normServices) > 0)
                <hr>
                <h5>Registrar Consumo Manual</h5>
                <form action="{{ route('pet-shop-consumptions.store') }}" method="POST" class="form-inline mb-3">
                    @csrf
                    <input type="hidden" name="subscription_id" value="{{ $petShopSubscription->id }}">
                    <select name="service_id" class="form-control form-control-sm mr-2" required>
                        <option value="">Selecione o serviço</option>
                        @foreach($normServices as $svc)
                            <option value="{{ $svc['service_id'] }}">{{ $svc['name'] }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="service_date" class="form-control form-control-sm mr-2" value="{{ date('Y-m-d') }}" required>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Consumir</button>
                </form>
                @endif

                <hr>
                <h5>Histórico de Sessões Consumidas</h5>
                @if($petShopSubscription->consumptions->count() > 0)
                <table class="table table-bordered table-striped table-sm">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Serviço</th>
                            <th>Economia</th>
                            <th>Responsável</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($petShopSubscription->consumptions->sortByDesc('service_date') as $c)
                        <tr>
                            <td>{{ $c->service_date->format('d/m/Y') }}</td>
                            <td>{{ $c->service->name ?? '-' }}</td>
                            <td class="text-success">R$ {{ number_format($c->savings_amount, 2, ',', '.') }}</td>
                            <td>{{ $c->user->name ?? '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                @else
                <p class="text-center text-muted small">Nenhum consumo registrado.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@include('vaccination-center._modals')
@endsection
