@extends('portal.layouts.app', ['title' => 'Início'])

@section('content')
@php
    $appointmentStatusTones = [
        'scheduled' => ['label' => 'Agendado', 'tone' => 'info'],
        'confirmed' => ['label' => 'Confirmado', 'tone' => 'success'],
        'in_progress' => ['label' => 'Em Andamento', 'tone' => 'warning'],
        'completed' => ['label' => 'Concluído', 'tone' => 'neutral'],
        'cancelled' => ['label' => 'Cancelado', 'tone' => 'danger'],
        'no_show' => ['label' => 'Não Compareceu', 'tone' => 'neutral'],
    ];

    $orderStatusTones = [
        'awaiting_delivery_review' => ['label' => 'Aguard. aprovação entrega', 'tone' => 'warning'],
        'awaiting_payment' => ['label' => 'Aguardando PIX', 'tone' => 'terracotta'],
        'paid' => ['label' => 'Pago', 'tone' => 'success'],
        'paid_late' => ['label' => 'Pago em análise', 'tone' => 'warning'],
        'in_service' => ['label' => 'Em atendimento', 'tone' => 'info'],
        'preparing' => ['label' => 'Em preparação', 'tone' => 'info'],
        'ready_for_pickup' => ['label' => 'Pronto para retirada', 'tone' => 'success'],
        'out_for_delivery' => ['label' => 'Saiu para entrega', 'tone' => 'info'],
        'completed' => ['label' => 'Concluído', 'tone' => 'neutral'],
        'cancelled' => ['label' => 'Cancelado', 'tone' => 'danger'],
        'expired' => ['label' => 'Expirado', 'tone' => 'neutral'],
    ];

    $firstName = trim(explode(' ', trim((string) $tutor->name))[0] ?? 'Tutor');
@endphp

{{-- Hero Editorial de Boas-Vindas --}}
<section class="portal-hero mb-6 portal-fade-in" aria-label="Resumo do Tutor">
    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
        <div class="max-w-2xl">
            <p class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-[#CFE0D5] mb-2">
                <i class="fas fa-paw" aria-hidden="true"></i>
                Painel do Tutor
            </p>
            <h1 class="portal-hero-title">Olá, {{ $firstName }}!</h1>
            <p class="portal-hero-sub mt-1.5">
                Acompanhe a saúde dos seus pets, agendamentos, pedidos e documentos em um só lugar.
            </p>
        </div>

        <div class="flex flex-wrap gap-2.5 shrink-0">
            <a href="{{ route('portal.appointments.create') }}" class="portal-hero-btn-light">
                <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                <span>Agendar</span>
            </a>
            <a href="{{ route('portal.store.index') }}" class="portal-hero-btn-accent">
                <i class="fas fa-store" aria-hidden="true"></i>
                <span>Loja Online</span>
                @if($cartItemsCount > 0)
                    <span class="ml-0.5 px-1.5 py-0.5 text-xs rounded-full bg-white text-[#9D4F30] font-bold portal-tabular">{{ $cartItemsCount }}</span>
                @endif
            </a>
            <a href="{{ route('portal.pets.create') }}" class="portal-hero-btn-ghost">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span>Novo Pet</span>
            </a>
        </div>
    </div>
</section>

{{-- Alerta de vacinas atrasadas --}}
@if($overdueVaccinationsCount > 0)
<div class="mb-6 portal-alert portal-alert--danger flex-col sm:flex-row sm:items-center justify-between portal-fade-in" role="alert">
    <div class="flex items-start sm:items-center gap-3">
        <i class="fas fa-exclamation-triangle text-xl mt-0.5 sm:mt-0 shrink-0" aria-hidden="true"></i>
        <div>
            <p class="font-bold">Você tem {{ $overdueVaccinationsCount }} vacina(s)/preventivo(s) em atraso</p>
            <p class="text-sm opacity-90">Mantenha a proteção do seu pet em dia agendando a aplicação.</p>
        </div>
    </div>
    <a href="{{ route('portal.vaccinations.index') }}" class="portal-btn portal-btn-danger text-sm whitespace-nowrap shrink-0">
        Ver Carteira
    </a>
</div>
@endif

{{-- Indicadores principais --}}
<section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5 mb-7" aria-label="Indicadores rápidos">
    <a href="{{ route('portal.pets.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon portal-kpi-icon--forest" aria-hidden="true"><i class="fas fa-paw"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $petsCount }}</p>
            <p class="portal-kpi-label truncate">Meus Pets</p>
        </div>
    </a>

    <a href="{{ route('portal.appointments.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon portal-kpi-icon--sage" aria-hidden="true"><i class="fas fa-calendar-check"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $upcomingAppointments }}</p>
            <p class="portal-kpi-label truncate">Consultas</p>
        </div>
    </a>

    <a href="{{ route('portal.vaccinations.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon {{ $overdueVaccinationsCount > 0 ? 'portal-kpi-icon--danger' : 'portal-kpi-icon--terracotta' }}" aria-hidden="true"><i class="fas fa-syringe"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $overdueVaccinationsCount + $upcomingVaccinationsCount }}</p>
            <p class="portal-kpi-label truncate">Vacinas</p>
        </div>
    </a>

    <a href="{{ route('portal.orders.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon portal-kpi-icon--sand" aria-hidden="true"><i class="fas fa-shopping-bag"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $activeOrdersCount }}</p>
            <p class="portal-kpi-label truncate">Pedidos Ativos</p>
        </div>
    </a>

    <a href="{{ route('portal.documents.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon portal-kpi-icon--info" aria-hidden="true"><i class="fas fa-file-medical"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $sharedExamsCount }}</p>
            <p class="portal-kpi-label truncate">Exames PDF</p>
        </div>
    </a>

    <a href="{{ route('portal.invoices.index') }}" class="portal-kpi portal-fade-in">
        <span class="portal-kpi-icon portal-kpi-icon--terracotta" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span>
        <div class="min-w-0">
            <p class="portal-kpi-value">{{ $pendingInvoices }}</p>
            <p class="portal-kpi-label truncate">Faturas</p>
        </div>
    </a>
</section>

{{-- Resumo dos Pets --}}
<section class="portal-card p-5 sm:p-6 portal-fade-in mb-6" aria-labelledby="sec-pets">
    <div class="flex items-center justify-between gap-3 mb-4">
        <h2 id="sec-pets" class="portal-section-title mb-0">
            <i class="fas fa-paw" aria-hidden="true"></i>
            Meus Pets
        </h2>
        <a href="{{ route('portal.pets.index') }}" class="portal-link text-sm inline-flex items-center gap-1.5">
            Ver todos <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </a>
    </div>

    @if($activePets->isEmpty())
        <x-portal.empty-state
            icon="fa-paw"
            title="Nenhum pet cadastrado ainda"
            description="Você ainda não possui pets cadastrados no portal."
            :action-url="route('portal.pets.create')"
            action-label="Cadastrar Primeiro Pet"
            action-icon="fa-plus"
        />
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
            @foreach($activePets->take(6) as $pet)
                <div class="portal-card-muted p-4 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        @if($pet->photo)
                            <img src="{{ route('portal.pets.photo', $pet->id) }}" alt="{{ $pet->name }}"
                                 class="w-12 h-12 rounded-2xl object-cover border border-[#E4DCCE] shrink-0">
                        @else
                            <div class="w-12 h-12 rounded-2xl bg-[#E8EFEA] text-[#163026] flex items-center justify-center shrink-0">
                                <i class="fas fa-paw" aria-hidden="true"></i>
                            </div>
                        @endif
                        <div class="min-w-0">
                            <p class="font-bold text-[#163026] truncate">{{ $pet->name }}</p>
                            <p class="text-xs text-[#5C6760] truncate">{{ $pet->species_label ?? $pet->species }} · {{ $pet->breed ?: 'SRD' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="{{ route('portal.pets.health', $pet->id) }}" title="Saúde e histórico de {{ $pet->name }}" aria-label="Saúde de {{ $pet->name }}"
                           class="inline-flex items-center justify-center px-3 min-h-[44px] rounded-xl text-xs font-semibold bg-white border border-[#D2C7B5] text-[#163026] hover:bg-[#F2ECE1] transition">
                            Saúde
                        </a>
                        <a href="{{ route('portal.pets.show', $pet->id) }}" title="Ficha do pet {{ $pet->name }}" aria-label="Ficha de {{ $pet->name }}"
                           class="inline-flex items-center justify-center px-3 min-h-[44px] rounded-xl text-xs font-semibold bg-[#163026] text-white hover:bg-[#264E3F] transition">
                            Ficha
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    {{-- Próximas Consultas --}}
    <section class="portal-card p-5 sm:p-6 portal-fade-in" aria-labelledby="sec-consultas">
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 id="sec-consultas" class="portal-section-title mb-0">
                <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                Próximas Consultas e Serviços
            </h2>
            <a href="{{ route('portal.appointments.index') }}" class="portal-link text-sm">Ver agenda</a>
        </div>

        @if($upcomingAppointmentsList->isEmpty())
            <x-portal.empty-state
                icon="fa-calendar-check"
                title="Sem agendamentos futuros"
                description="Nenhum agendamento futuro encontrado."
                :action-url="route('portal.appointments.create')"
                action-label="Agendar agora"
                action-icon="fa-calendar-plus"
                class="py-7"
            />
        @else
            <div class="space-y-3">
                @foreach($upcomingAppointmentsList as $appt)
                    @php
                        $st = $appointmentStatusTones[$appt->status] ?? ['label' => $appt->status, 'tone' => 'neutral'];
                    @endphp
                    <a href="{{ route('portal.appointments.show', $appt->id) }}"
                       class="portal-card-muted flex items-center justify-between p-3.5 gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-[#163026] truncate">{{ $appt->pet->name ?? 'Pet' }}</p>
                            <p class="text-sm text-[#414B45] portal-tabular">
                                {{ \Carbon\Carbon::parse($appt->date)->format('d/m/Y') }} às {{ \Carbon\Carbon::parse($appt->time)->format('H:i') }}
                            </p>
                            @if($appt->branch)
                                <p class="text-xs text-[#5C6760] truncate">{{ $appt->branch->name }}</p>
                            @endif
                        </div>
                        <x-portal.status-badge :tone="$st['tone']">{{ $st['label'] }}</x-portal.status-badge>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Pedidos Online Recentes --}}
    <section class="portal-card p-5 sm:p-6 portal-fade-in" aria-labelledby="sec-pedidos">
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 id="sec-pedidos" class="portal-section-title mb-0">
                <i class="fas fa-shopping-bag" aria-hidden="true"></i>
                Pedidos Recentes
            </h2>
            <a href="{{ route('portal.orders.index') }}" class="portal-link text-sm">Ver pedidos</a>
        </div>

        @if($recentOrders->isEmpty())
            <x-portal.empty-state
                icon="fa-store"
                title="Nenhum pedido realizado"
                description="Você ainda não realizou pedidos na loja online."
                :action-url="route('portal.store.index')"
                action-label="Conhecer a Loja"
                action-icon="fa-store"
                class="py-7"
            />
        @else
            <div class="space-y-3">
                @foreach($recentOrders as $order)
                    @php
                        $ost = $orderStatusTones[$order->status] ?? ['label' => $order->status, 'tone' => 'neutral'];
                    @endphp
                    <a href="{{ route('portal.orders.show', $order->id) }}"
                       class="portal-card-muted flex items-center justify-between p-3.5 gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-[#163026] portal-tabular">{{ $order->order_number }}</p>
                            <p class="text-xs text-[#5C6760] portal-tabular">
                                {{ $order->items_count }} item(ns) · R$ {{ number_format((float) $order->total, 2, ',', '.') }}
                            </p>
                        </div>
                        <x-portal.status-badge :tone="$ost['tone']">{{ $ost['label'] }}</x-portal.status-badge>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    {{-- Vacinas e Preventivos --}}
    <section class="portal-card p-5 sm:p-6 portal-fade-in" aria-labelledby="sec-vacinas">
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 id="sec-vacinas" class="portal-section-title mb-0">
                <i class="fas fa-syringe" aria-hidden="true"></i>
                Vacinas e Preventivos
            </h2>
            <a href="{{ route('portal.vaccinations.index') }}" class="portal-link text-sm">Carteira completa</a>
        </div>

        @if($attentionVaccinations->isEmpty())
            <div class="portal-alert portal-alert--success text-sm">
                <i class="fas fa-check-circle text-lg shrink-0 mt-0.5" aria-hidden="true"></i>
                <span>Nenhuma vacina pendente ou vencida para os próximos 30 dias.</span>
            </div>
        @else
            <div class="space-y-3">
                @foreach($attentionVaccinations as $vac)
                    @php
                        $isOverdue = $vac->next_date && $vac->next_date->lt(today());
                    @endphp
                    <div class="flex items-center justify-between p-3.5 rounded-xl gap-3 border {{ $isOverdue ? 'bg-[#FBEAEA] border-[#F3CACA]' : 'bg-[#FBF3E2] border-[#EFE0BC]' }}">
                        <div class="min-w-0">
                            <p class="font-bold text-[#163026] truncate">{{ $vac->pet->name ?? 'Pet' }} — {{ $vac->vaccine ?? 'Vacina' }}</p>
                            <p class="text-xs font-semibold portal-tabular {{ $isOverdue ? 'text-[#9B2C2C]' : 'text-[#855A10]' }}">
                                {{ $isOverdue ? 'Atrasada desde' : 'Próxima dose em' }} {{ $vac->next_date->format('d/m/Y') }}
                            </p>
                        </div>
                        <a href="{{ route('portal.appointments.create', ['pet_id' => $vac->pet_id, 'reason' => 'Vacinação - ' . ($vac->vaccine ?? 'Vacina')]) }}"
                           class="inline-flex items-center justify-center px-3.5 min-h-[44px] rounded-xl text-xs font-bold text-white whitespace-nowrap transition {{ $isOverdue ? 'bg-[#9B2C2C] hover:bg-[#7D2222]' : 'bg-[#9D4F30] hover:bg-[#8F4B2F]' }}">
                            Agendar
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Últimos Exames e Notificações --}}
    <div class="space-y-6">
        <section class="portal-card p-5 sm:p-6 portal-fade-in" aria-labelledby="sec-exames">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 id="sec-exames" class="portal-section-title mb-0">
                    <i class="fas fa-file-pdf" aria-hidden="true"></i>
                    Exames e Laudos Liberados
                </h2>
                <a href="{{ route('portal.exams.index') }}" class="portal-link text-sm">Ver todos</a>
            </div>

            @if($recentSharedExams->isEmpty())
                <p class="text-sm text-[#5C6760]">Nenhum resultado de exame liberado recentemente.</p>
            @else
                <div class="space-y-2.5">
                    @foreach($recentSharedExams as $exam)
                        <a href="{{ route('portal.exams.index', ['pet_id' => $exam->pet_id]) }}"
                           class="portal-card-muted flex items-center justify-between p-3.5 gap-3">
                            <div class="min-w-0">
                                <p class="font-bold text-sm text-[#163026] truncate">{{ $exam->exam_name }}</p>
                                <p class="text-xs text-[#5C6760] portal-tabular">
                                    {{ $exam->pet->name ?? 'Pet' }} · {{ $exam->exam_date ? $exam->exam_date->format('d/m/Y') : '-' }}
                                </p>
                            </div>
                            <x-portal.status-badge tone="info">{{ $exam->attachments_count }} PDF(s)</x-portal.status-badge>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="portal-card p-5 sm:p-6 portal-fade-in" aria-labelledby="sec-notifs">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 id="sec-notifs" class="portal-section-title mb-0 flex-wrap">
                    <i class="fas fa-bell" aria-hidden="true"></i>
                    Notificações Recentes
                    @if($unreadNotificationsCount > 0)
                        <x-portal.status-badge tone="terracotta">{{ $unreadNotificationsCount }} não lida(s)</x-portal.status-badge>
                    @endif
                </h2>
                <a href="{{ route('portal.notifications.index') }}" class="portal-link text-sm">Abrir central</a>
            </div>

            @if($recentNotifications->isEmpty())
                <p class="text-sm text-[#5C6760]">Sem notificações no momento.</p>
            @else
                <div class="space-y-2.5">
                    @foreach($recentNotifications as $notif)
                        <div class="p-3.5 rounded-xl border {{ $notif->read_at ? 'bg-[#FAF8F4] border-[#E4DCCE]' : 'bg-[#E8EFEA] border-[#C7DDD0]' }}">
                            <p class="text-sm font-bold text-[#163026]">{{ $notif->title }}</p>
                            <p class="text-xs text-[#414B45] mt-0.5 leading-relaxed">{{ $notif->body }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
