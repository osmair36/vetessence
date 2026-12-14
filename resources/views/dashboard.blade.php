@extends('layouts.adminlte', ['title' => 'Dashboard'])

@section('content')
@php
    $gcTop = $groomingAlerts['counts'] ?? null;
    $hasGroomingAlertTop = $gcTop && (
        ($gcTop['today_active'] ?? 0) > 0
        || ($gcTop['tomorrow_total'] ?? 0) > 0
        || ($gcTop['unscheduled_packages'] ?? 0) > 0
    );
@endphp

@if($hasGroomingAlertTop && \Illuminate\Support\Facades\Gate::any(['atendimentos', 'lembrete-vacinas', 'pet-shop-subscriptions.view']))
<div class="alert alert-light border-left border-info shadow-sm d-flex justify-content-between align-items-center flex-wrap mb-3" style="border-left-width: 5px !important; background: #eef9f7;">
    <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
        <span class="badge badge-info p-2"><i class="fas fa-bell fa-lg"></i></span>
        <div>
            <strong class="text-dark"><i class="fas fa-bath text-teal mr-1"></i> Lembrete de Banho &amp; Tosa / Pacotes:</strong>
            <span class="ml-1">
                @if(($gcTop['today_active'] ?? 0) > 0)
                    <span class="badge badge-danger">{{ $gcTop['today_active'] }} banho(s) ativo(s) hoje</span>
                @endif
                @if(($gcTop['today_late'] ?? 0) > 0)
                    <span class="badge badge-warning">{{ $gcTop['today_late'] }} aguardando chegada</span>
                @endif
                @if(($gcTop['tomorrow_total'] ?? 0) > 0)
                    <span class="badge badge-info">{{ $gcTop['tomorrow_total'] }} previsto(s) amanhã</span>
                @endif
                @if(($gcTop['unscheduled_packages'] ?? 0) > 0)
                    <span class="badge badge-purple">{{ $gcTop['unscheduled_packages'] }} pacote(s) sem horário agendado</span>
                @endif
            </span>
        </div>
    </div>
    <div class="mt-2 mt-md-0">
        <a href="#painel-banho-tosa" class="btn btn-xs btn-info mr-1">
            <i class="fas fa-arrow-down mr-1"></i> Ver Lembretes
        </a>
        @can('atendimentos')
        <a href="{{ route('grooming-board.index') }}" class="btn btn-xs btn-primary">
            <i class="fas fa-columns mr-1"></i> Abrir Quadro
        </a>
        @endcan
    </div>
</div>
@endif

@if(!empty($expirySummary) && ($expirySummary['total_attention'] ?? 0) > 0)
<div class="alert alert-{{ ($expirySummary['expired_count'] ?? 0) > 0 ? 'danger' : 'warning' }} d-flex justify-content-between align-items-center flex-wrap py-2 mb-3">
    <div>
        <i class="fas fa-calendar-times mr-1"></i>
        <strong>Controle de Validade de Produtos:</strong>
        @if(($expirySummary['expired_count'] ?? 0) > 0)
            <span class="badge badge-dark ml-1">{{ $expirySummary['expired_count'] }} vencido(s)</span>
        @endif
        @if(($expirySummary['expiring_count'] ?? 0) > 0)
            <span class="badge badge-light ml-1">{{ $expirySummary['expiring_count'] }} próximo(s) do vencimento (até {{ $expirySummary['max_days'] ?? 30 }}d)</span>
        @endif
        <small class="d-block mt-1">
            Avisos internos configurados: {{ $expirySummary['alert_days']['stage_1'] ?? 30 }}d, {{ $expirySummary['alert_days']['stage_2'] ?? 15 }}d e {{ $expirySummary['alert_days']['stage_3'] ?? 7 }}d antes do vencimento.
        </small>
    </div>
    <div class="mt-2 mt-md-0">
        <a href="{{ route('stock.expiring') }}" class="btn btn-xs btn-light text-dark font-weight-bold">
            <i class="fas fa-eye mr-1"></i> Ver Validades e Configurar Avisos
        </a>
    </div>
</div>
@endif

<div class="row">
    <div class="col-lg-3 col-6">
        <div class="small-box bg-info">
            <div class="inner">
                <h3>{{ $stats['todayAppointments'] ?? 0 }}</h3>
                <p>Consultas Hoje</p>
            </div>
            <div class="icon"><i class="fas fa-calendar-check"></i></div>
            <a href="{{ route('appointments.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-success">
            <div class="inner">
                <h3>{{ $stats['totalPets'] ?? 0 }}</h3>
                <p>Total de Pets</p>
            </div>
            <div class="icon"><i class="fas fa-paw"></i></div>
            <a href="{{ route('pets.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-purple">
            <div class="inner">
                <h3>R$ {{ number_format($stats['monthRevenue'] ?? 0, 2, ',', '.') }}</h3>
                <p>Receita do Mês</p>
            </div>
            <div class="icon"><i class="fas fa-dollar-sign"></i></div>
            <a href="{{ route('invoices.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-danger">
            <div class="inner">
                <h3>{{ $stats['lowStock'] ?? 0 }}</h3>
                <p>Estoque Baixo</p>
            </div>
            <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
            <a href="{{ route('products.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-warning">
            <div class="inner">
                <h3>{{ $stats['todayRevenue'] ? 'R$ ' . number_format($stats['todayRevenue'], 2, ',', '.') : 'R$ 0,00' }}</h3>
                <p>Receita Hoje</p>
            </div>
            <div class="icon"><i class="fas fa-money-bill-wave"></i></div>
            <a href="{{ route('invoices.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-primary">
            <div class="inner">
                <h3>{{ $stats['todayProcedures'] ?? 0 }}</h3>
                <p>Atendimentos Hoje</p>
            </div>
            <div class="icon"><i class="fas fa-stethoscope"></i></div>
            <a href="{{ route('medical-records.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-secondary">
            <div class="inner">
                <h3>{{ $stats['activeHospitalizations'] ?? 0 }}</h3>
                <p>Internados</p>
            </div>
            <div class="icon"><i class="fas fa-procedures"></i></div>
            <a href="{{ route('hospitalizations.index') }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-maroon">
            <div class="inner">
                <h3>{{ $stats['overdueParasiteControls'] ?? 0 }}</h3>
                <p>Parasitários Atrasados</p>
            </div>
            <div class="icon"><i class="fas fa-bug"></i></div>
            <a href="{{ route('vaccinations.index', ['status' => 'overdue']) }}" class="small-box-footer">Ver mais <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    @can('financeiro')
    <div class="col-lg-3 col-6">
        <div class="small-box bg-teal">
            <div class="inner">
                <h3>{{ $stats['onlineOrdersPending'] ?? 0 }}</h3>
                <p>
                    Pedidos Online
                    @if(($stats['onlineOrdersDeliveryReview'] ?? 0) > 0)
                        <span class="badge badge-warning ml-1">{{ $stats['onlineOrdersDeliveryReview'] }} entrega(s) p/ conferir</span>
                    @endif
                </p>
            </div>
            <div class="icon"><i class="fab fa-whatsapp"></i></div>
            <a href="{{ route('online-orders.index') }}" class="small-box-footer">Gerenciar pedidos <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    @endcan
</div>

@include('dashboard._grooming_alerts')
@include('dashboard._vaccination_panel')
@include('vaccination-center._modals')

@endsection
