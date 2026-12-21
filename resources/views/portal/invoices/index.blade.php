@extends('portal.layouts.app', ['title' => 'Faturas'])

@section('content')
<x-portal.page-header
    kicker="Financeiro"
    title="Minhas Faturas"
    subtitle="Consulte suas faturas, comprovantes em PDF e opções de pagamento por PIX."
    icon="fa-file-invoice-dollar"
    :back-url="route('portal.dashboard')"
    back-label="Início"
/>

@if($invoices->isEmpty())
    <x-portal.empty-state
        icon="fa-file-invoice-dollar"
        title="Nenhuma fatura encontrada"
        description="Quando houver faturas emitidas pela clínica, elas estarão disponíveis aqui."
    />
@else
    <div class="space-y-3.5">
        @foreach($invoices as $invoice)
            @php
                $invTone = match ($invoice->status) {
                    'paid' => 'success',
                    'pending' => 'warning',
                    'overdue' => 'danger',
                    default => 'neutral',
                };
                $invLabel = match ($invoice->status) {
                    'paid' => 'Pago',
                    'pending' => 'Pendente',
                    'overdue' => 'Vencido',
                    default => 'Cancelado',
                };
                $invIconClass = match ($invoice->status) {
                    'paid' => 'portal-kpi-icon--forest',
                    'overdue' => 'portal-kpi-icon--danger',
                    default => 'portal-kpi-icon--terracotta',
                };
                $invAmount = $invoice->total ?? $invoice->amount ?? 0;
            @endphp
            <a href="{{ route('portal.invoices.show', $invoice->id) }}"
               class="portal-card portal-card--interactive p-5 flex items-center justify-between gap-4 portal-fade-in">
                <div class="flex items-center gap-4 min-w-0">
                    <span class="portal-kpi-icon {{ $invIconClass }}" aria-hidden="true">
                        <i class="fas fa-file-invoice"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="portal-display text-lg font-semibold text-[#163026] portal-tabular">Fatura #{{ $invoice->id }}</p>
                        <p class="text-xs text-[#5C6760] portal-tabular mt-0.5">{{ $invoice->created_at?->format('d/m/Y') }}</p>
                    </div>
                </div>
                <div class="text-right shrink-0">
                    <p class="portal-display text-xl font-semibold text-[#163026] portal-tabular">R$ {{ number_format((float) $invAmount, 2, ',', '.') }}</p>
                    <x-portal.status-badge :tone="$invTone" class="mt-1">{{ $invLabel }}</x-portal.status-badge>
                </div>
            </a>
        @endforeach
    </div>
    @if(method_exists($invoices, 'links'))
        <div class="mt-6">{{ $invoices->links() }}</div>
    @endif
@endif
@endsection
