@extends('portal.layouts.app', ['title' => 'Início'])

@section('content')
@php
    $appointmentStatusLabels = [
        'scheduled' => ['label' => 'Agendado', 'class' => 'bg-blue-100 text-blue-700'],
        'confirmed' => ['label' => 'Confirmado', 'class' => 'bg-green-100 text-green-700'],
        'in_progress' => ['label' => 'Em Andamento', 'class' => 'bg-amber-100 text-amber-800'],
        'completed' => ['label' => 'Concluído', 'class' => 'bg-gray-100 text-gray-700'],
        'cancelled' => ['label' => 'Cancelado', 'class' => 'bg-red-100 text-red-700'],
        'no_show' => ['label' => 'Não Compareceu', 'class' => 'bg-gray-100 text-gray-600'],
    ];

    $orderStatusLabels = [
        'awaiting_delivery_review' => ['label' => 'Aguard. aprovação entrega', 'class' => 'bg-amber-100 text-amber-800'],
        'awaiting_payment' => ['label' => 'Aguardando PIX', 'class' => 'bg-yellow-100 text-yellow-800'],
        'paid' => ['label' => 'Pago', 'class' => 'bg-green-100 text-green-800'],
        'paid_late' => ['label' => 'Pago em análise', 'class' => 'bg-orange-100 text-orange-800'],
        'in_service' => ['label' => 'Em atendimento', 'class' => 'bg-blue-100 text-blue-800'],
        'preparing' => ['label' => 'Em preparação', 'class' => 'bg-indigo-100 text-indigo-800'],
        'ready_for_pickup' => ['label' => 'Pronto para retirada', 'class' => 'bg-emerald-100 text-emerald-800'],
        'out_for_delivery' => ['label' => 'Saiu para entrega', 'class' => 'bg-cyan-100 text-cyan-800'],
        'completed' => ['label' => 'Concluído', 'class' => 'bg-gray-100 text-gray-700'],
        'cancelled' => ['label' => 'Cancelado', 'class' => 'bg-red-100 text-red-700'],
        'expired' => ['label' => 'Expirado', 'class' => 'bg-gray-100 text-gray-600'],
    ];

    $firstName = trim(explode(' ', trim((string) $tutor->name))[0] ?? 'Tutor');
@endphp

{{-- Cabeçalho de boas-vindas e atalhos rápidos --}}
<div class="mb-6 portal-fade-in">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-3">
                <i class="fas fa-paw" style="color: var(--brand-primary, #455e36)"></i>
                Olá, {{ $firstName }}!
            </h1>
            <p class="text-base text-gray-500 mt-1">
                Acompanhe a saúde dos seus pets, agendamentos, pedidos e documentos em um só lugar.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('portal.appointments.create') }}"
               class="portal-btn text-white text-sm" style="background-color: var(--brand-primary, #455e36)">
                <i class="fas fa-calendar-plus"></i>
                Agendar
            </a>
            <a href="{{ route('portal.store.index') }}"
               class="portal-btn bg-emerald-600 hover:bg-emerald-700 text-white text-sm">
                <i class="fas fa-store"></i>
                Loja Online
                @if($cartItemsCount > 0)
                    <span class="ml-1 px-1.5 py-0.5 text-xs rounded-full bg-white text-emerald-700 font-bold">{{ $cartItemsCount }}</span>
                @endif
            </a>
            <a href="{{ route('portal.pets.create') }}"
               class="portal-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm">
                <i class="fas fa-plus"></i>
                Novo Pet
            </a>
        </div>
    </div>
</div>

{{-- Alerta de vacinas atrasadas, se houver --}}
@if($overdueVaccinationsCount > 0)
<div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 portal-fade-in" role="alert">
    <div class="flex items-center gap-3 text-red-800">
        <i class="fas fa-exclamation-triangle text-xl text-red-600"></i>
        <div>
            <p class="font-semibold">Você tem {{ $overdueVaccinationsCount }} vacina(s)/preventivo(s) em atraso</p>
            <p class="text-sm text-red-700">Mantenha a proteção do seu pet em dia agendando a aplicação.</p>
        </div>
    </div>
    <a href="{{ route('portal.vaccinations.index') }}" class="portal-btn bg-red-600 hover:bg-red-700 text-white text-sm whitespace-nowrap">
        Ver Carteira
    </a>
</div>
@endif

{{-- Indicadores principais --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-8">
    <a href="{{ route('portal.pets.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                <i class="fas fa-paw text-blue-600 text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $petsCount }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Meus Pets</p>
            </div>
        </div>
    </a>

    <a href="{{ route('portal.appointments.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                <i class="fas fa-calendar-check text-green-600 text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $upcomingAppointments }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Consultas</p>
            </div>
        </div>
    </a>

    <a href="{{ route('portal.vaccinations.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full {{ $overdueVaccinationsCount > 0 ? 'bg-red-100' : 'bg-orange-100' }} flex items-center justify-center shrink-0">
                <i class="fas fa-syringe {{ $overdueVaccinationsCount > 0 ? 'text-red-600' : 'text-orange-600' }} text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $overdueVaccinationsCount + $upcomingVaccinationsCount }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Vacinas</p>
            </div>
        </div>
    </a>

    <a href="{{ route('portal.orders.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-emerald-100 flex items-center justify-center shrink-0">
                <i class="fas fa-shopping-bag text-emerald-600 text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $activeOrdersCount }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Pedidos Ativos</p>
            </div>
        </div>
    </a>

    <a href="{{ route('portal.documents.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-indigo-100 flex items-center justify-center shrink-0">
                <i class="fas fa-file-medical text-indigo-600 text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $sharedExamsCount }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Exames PDF</p>
            </div>
        </div>
    </a>

    <a href="{{ route('portal.invoices.index') }}" class="portal-card p-4 sm:p-5 block portal-fade-in">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-yellow-100 flex items-center justify-center shrink-0">
                <i class="fas fa-file-invoice-dollar text-yellow-600 text-lg"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $pendingInvoices }}</p>
                <p class="text-xs sm:text-sm text-gray-500">Faturas</p>
            </div>
        </div>
    </a>
</div>

{{-- Resumo dos Pets --}}
<div class="portal-card p-6 portal-fade-in mb-6">
    <div class="flex items-center justify-between mb-4">
        <h2 class="portal-section-title mb-0">
            <i class="fas fa-paw"></i>
            Meus Pets
        </h2>
        <a href="{{ route('portal.pets.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
            Ver todos <i class="fas fa-arrow-right ml-1"></i>
        </a>
    </div>

    @if($activePets->isEmpty())
        <div class="p-6 bg-gray-50 rounded-xl text-center">
            <i class="fas fa-paw text-4xl text-gray-300 mb-2"></i>
            <p class="text-gray-600 mb-3">Você ainda não possui pets cadastrados no portal.</p>
            <a href="{{ route('portal.pets.create') }}" class="portal-btn text-white text-sm" style="background-color: var(--brand-primary, #455e36)">
                <i class="fas fa-plus"></i>
                Cadastrar Primeiro Pet
            </a>
        </div>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($activePets->take(6) as $pet)
                <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        @if($pet->photo)
                            <img src="{{ route('portal.pets.photo', $pet->id) }}" alt="{{ $pet->name }}"
                                 class="w-12 h-12 rounded-full object-cover border border-gray-200 shrink-0">
                        @else
                            <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                                <i class="fas fa-paw text-green-700"></i>
                            </div>
                        @endif
                        <div class="min-w-0">
                            <p class="font-bold text-gray-800 truncate">{{ $pet->name }}</p>
                            <p class="text-xs text-gray-500 truncate">{{ $pet->species_label ?? $pet->species }} · {{ $pet->breed ?: 'SRD' }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <a href="{{ route('portal.pets.health', $pet->id) }}" title="Saúde e histórico"
                           class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-100">
                            Saúde
                        </a>
                        <a href="{{ route('portal.pets.show', $pet->id) }}" title="Ficha do pet"
                           class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-white" style="background-color: var(--brand-primary, #455e36)">
                            Ficha
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    {{-- Próximas Consultas --}}
    <div class="portal-card p-6 portal-fade-in">
        <div class="flex items-center justify-between mb-4">
            <h2 class="portal-section-title mb-0">
                <i class="fas fa-calendar-alt"></i>
                Próximas Consultas e Serviços
            </h2>
            <a href="{{ route('portal.appointments.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
                Ver agenda
            </a>
        </div>

        @if($upcomingAppointmentsList->isEmpty())
            <div class="p-6 bg-gray-50 rounded-xl text-center">
                <p class="text-sm text-gray-500 mb-3">Nenhum agendamento futuro encontrado.</p>
                <a href="{{ route('portal.appointments.create') }}" class="portal-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-100 text-sm">
                    <i class="fas fa-calendar-plus"></i>
                    Agendar agora
                </a>
            </div>
        @else
            <div class="space-y-3">
                @foreach($upcomingAppointmentsList as $appt)
                    @php
                        $st = $appointmentStatusLabels[$appt->status] ?? ['label' => $appt->status, 'class' => 'bg-gray-100 text-gray-600'];
                    @endphp
                    <a href="{{ route('portal.appointments.show', $appt->id) }}"
                       class="flex items-center justify-between p-3.5 bg-gray-50 rounded-xl hover:bg-gray-100 transition gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800 truncate">{{ $appt->pet->name ?? 'Pet' }}</p>
                            <p class="text-sm text-gray-600">
                                {{ \Carbon\Carbon::parse($appt->date)->format('d/m/Y') }} às {{ \Carbon\Carbon::parse($appt->time)->format('H:i') }}
                            </p>
                            @if($appt->branch)
                                <p class="text-xs text-gray-400 truncate">{{ $appt->branch->name }}</p>
                            @endif
                        </div>
                        <span class="portal-badge {{ $st['class'] }}">{{ $st['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Pedidos Online Recentes --}}
    <div class="portal-card p-6 portal-fade-in">
        <div class="flex items-center justify-between mb-4">
            <h2 class="portal-section-title mb-0">
                <i class="fas fa-shopping-bag"></i>
                Pedidos Recentes
            </h2>
            <a href="{{ route('portal.orders.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
                Ver pedidos
            </a>
        </div>

        @if($recentOrders->isEmpty())
            <div class="p-6 bg-gray-50 rounded-xl text-center">
                <p class="text-sm text-gray-500 mb-3">Você ainda não realizou pedidos na loja online.</p>
                <a href="{{ route('portal.store.index') }}" class="portal-btn bg-emerald-600 hover:bg-emerald-700 text-white text-sm">
                    <i class="fas fa-store"></i>
                    Conhecer a Loja
                </a>
            </div>
        @else
            <div class="space-y-3">
                @foreach($recentOrders as $order)
                    @php
                        $ost = $orderStatusLabels[$order->status] ?? ['label' => $order->status, 'class' => 'bg-gray-100 text-gray-600'];
                    @endphp
                    <a href="{{ route('portal.orders.show', $order->id) }}"
                       class="flex items-center justify-between p-3.5 bg-gray-50 rounded-xl hover:bg-gray-100 transition gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800">{{ $order->order_number }}</p>
                            <p class="text-xs text-gray-500">
                                {{ $order->items_count }} item(ns) · R$ {{ number_format((float) $order->total, 2, ',', '.') }}
                            </p>
                        </div>
                        <span class="portal-badge {{ $ost['class'] }}">{{ $ost['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    {{-- Vacinas e Preventivos --}}
    <div class="portal-card p-6 portal-fade-in">
        <div class="flex items-center justify-between mb-4">
            <h2 class="portal-section-title mb-0">
                <i class="fas fa-syringe"></i>
                Vacinas e Preventivos
            </h2>
            <a href="{{ route('portal.vaccinations.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
                Carteira completa
            </a>
        </div>

        @if($attentionVaccinations->isEmpty())
            <div class="p-5 bg-green-50 border border-green-200 rounded-xl text-sm text-green-800 flex items-center gap-3">
                <i class="fas fa-check-circle text-green-600 text-lg"></i>
                <span>Nenhuma vacina pendente ou vencida para os próximos 30 dias.</span>
            </div>
        @else
            <div class="space-y-3">
                @foreach($attentionVaccinations as $vac)
                    @php
                        $isOverdue = $vac->next_date && $vac->next_date->lt(today());
                    @endphp
                    <div class="flex items-center justify-between p-3.5 rounded-xl gap-3 {{ $isOverdue ? 'bg-red-50 border border-red-200' : 'bg-orange-50' }}">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800 truncate">{{ $vac->pet->name ?? 'Pet' }} — {{ $vac->vaccine ?? 'Vacina' }}</p>
                            <p class="text-xs {{ $isOverdue ? 'text-red-700 font-semibold' : 'text-orange-700' }}">
                                {{ $isOverdue ? 'Atrasada desde' : 'Próxima dose em' }} {{ $vac->next_date->format('d/m/Y') }}
                            </p>
                        </div>
                        <a href="{{ route('portal.appointments.create', ['pet_id' => $vac->pet_id, 'reason' => 'Vacinação - ' . ($vac->vaccine ?? 'Vacina')]) }}"
                           class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white whitespace-nowrap {{ $isOverdue ? 'bg-red-600 hover:bg-red-700' : 'bg-orange-500 hover:bg-orange-600' }}">
                            Agendar
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Últimos Exames e Notificações --}}
    <div class="space-y-6">
        <div class="portal-card p-6 portal-fade-in">
            <div class="flex items-center justify-between mb-4">
                <h2 class="portal-section-title mb-0">
                    <i class="fas fa-file-pdf"></i>
                    Exames e Laudos Liberados
                </h2>
                <a href="{{ route('portal.exams.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
                    Ver todos
                </a>
            </div>
            @if($recentSharedExams->isEmpty())
                <p class="text-sm text-gray-500">Nenhum resultado de exame liberado recentemente.</p>
            @else
                <div class="space-y-2.5">
                    @foreach($recentSharedExams as $exam)
                        <a href="{{ route('portal.exams.index', ['pet_id' => $exam->pet_id]) }}"
                           class="flex items-center justify-between p-3 bg-gray-50 rounded-xl hover:bg-gray-100 transition gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-sm text-gray-800 truncate">{{ $exam->exam_name }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ $exam->pet->name ?? 'Pet' }} · {{ $exam->exam_date ? $exam->exam_date->format('d/m/Y') : '-' }}
                                </p>
                            </div>
                            <span class="portal-badge bg-indigo-100 text-indigo-700">
                                {{ $exam->attachments_count }} PDF(s)
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="portal-card p-6 portal-fade-in">
            <div class="flex items-center justify-between mb-4">
                <h2 class="portal-section-title mb-0">
                    <i class="fas fa-bell"></i>
                    Notificações Recentes
                    @if($unreadNotificationsCount > 0)
                        <span class="portal-badge bg-red-100 text-red-700">{{ $unreadNotificationsCount }} não lida(s)</span>
                    @endif
                </h2>
                <a href="{{ route('portal.notifications.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--brand-primary, #455e36)">
                    Abrir central
                </a>
            </div>
            @if($recentNotifications->isEmpty())
                <p class="text-sm text-gray-500">Sem notificações no momento.</p>
            @else
                <div class="space-y-2.5">
                    @foreach($recentNotifications as $notif)
                        <div class="p-3 rounded-xl {{ $notif->read_at ? 'bg-gray-50' : 'bg-blue-50 border border-blue-200' }}">
                            <p class="text-sm font-semibold text-gray-800">{{ $notif->title }}</p>
                            <p class="text-xs text-gray-600 mt-0.5">{{ $notif->body }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
