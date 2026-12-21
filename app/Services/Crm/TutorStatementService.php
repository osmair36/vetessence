<?php

namespace App\Services\Crm;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\Tutor;
use App\Models\TutorAccountEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TutorStatementService
{
    public function __construct(
        private readonly TutorAccountService $accountService
    ) {}

    /**
     * Retorna o extrato financeiro consolidado do tutor com filtros de período,
     * animal, categoria de produto/serviço, unidade e situação.
     */
    public function getStatement(Tutor $tutor, array $filters = [], ?int $forcedBranchId = null): array
    {
        $dateFrom = !empty($filters['date_from']) ? Carbon::parse($filters['date_from'])->startOfDay() : null;
        $dateTo = !empty($filters['date_to']) ? Carbon::parse($filters['date_to'])->endOfDay() : null;
        $petId = !empty($filters['pet_id']) ? (int) $filters['pet_id'] : null;
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $branchId = $forcedBranchId ?? (!empty($filters['branch_id']) ? (int) $filters['branch_id'] : null);
        $status = !empty($filters['status']) && $filters['status'] !== 'all' ? (string) $filters['status'] : null;
        $entryType = !empty($filters['type']) && $filters['type'] !== 'all' ? (string) $filters['type'] : null;

        // 1. Faturas (com itens, produtos/serviços, pagamentos, estornos, pet, filial)
        $invoicesQuery = Invoice::withoutBranch()
            ->where('tutor_id', $tutor->id)
            ->with([
                'pet:id,name,species',
                'branch:id,name',
                'items.product:id,name,category_id',
                'items.service:id,name,category_id',
                'payments.receiver:id,name',
                'refunds.processor:id,name',
            ])
            ->orderByDesc('created_at');

        if ($dateFrom) {
            $invoicesQuery->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $invoicesQuery->where('created_at', '<=', $dateTo);
        }
        if ($petId) {
            $invoicesQuery->where('pet_id', $petId);
        }
        if ($branchId) {
            $invoicesQuery->where('branch_id', $branchId);
        }
        if ($status) {
            $invoicesQuery->where('status', $status);
        }
        if ($categoryId) {
            $invoicesQuery->whereHas('items', function ($q) use ($categoryId) {
                $q->whereHas('product', fn ($pq) => $pq->where('category_id', $categoryId))
                  ->orWhereHas('service', fn ($sq) => $sq->where('category_id', $categoryId));
            });
        }

        $invoices = $invoicesQuery->get();

        // 2. Lançamentos da conta-corrente (ledger imutável)
        $ledgerQuery = TutorAccountEntry::query()
            ->where('tutor_id', $tutor->id)
            ->with(['branch:id,name', 'pet:id,name', 'invoice:id,invoice_number', 'user:id,name', 'authorizedBy:id,name'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($dateFrom) {
            $ledgerQuery->where('occurred_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $ledgerQuery->where('occurred_at', '<=', $dateTo);
        }
        if ($petId) {
            $ledgerQuery->where('pet_id', $petId);
        }
        if ($branchId) {
            $ledgerQuery->where('branch_id', $branchId);
        }

        $ledgerEntries = $ledgerQuery->get();

        // 3. Montar linha do tempo consolidada (unificada)
        $timeline = collect();

        if ($entryType === null || $entryType === 'invoices') {
            foreach ($invoices as $inv) {
                $paidAmount = $inv->payments->where('status', InvoicePayment::STATUS_CONFIRMED)->sum('amount');
                $timeline->push([
                    'kind' => 'invoice',
                    'kind_label' => 'Fatura / Venda',
                    'date' => $inv->created_at,
                    'reference' => $inv->invoice_number,
                    'description' => $inv->items->pluck('description')->take(3)->implode(', ') ?: ($inv->notes ?: 'Fatura'),
                    'pet_name' => $inv->pet?->name,
                    'branch_name' => $inv->branch?->name,
                    'status' => $inv->status,
                    'amount' => (float) $inv->total,
                    'paid_amount' => (float) $paidAmount,
                    'signed_display' => -(float) $inv->total,
                    'payment_method' => $inv->payment_method,
                    'url' => route('invoices.show', $inv->id),
                    'items_count' => $inv->items->count(),
                ]);
            }
        }

        if ($entryType === null || $entryType === 'payments') {
            foreach ($invoices as $inv) {
                foreach ($inv->payments as $pay) {
                    $timeline->push([
                        'kind' => 'payment',
                        'kind_label' => 'Pagamento',
                        'date' => $pay->paid_at ?? $pay->created_at,
                        'reference' => $inv->invoice_number,
                        'description' => $pay->method_label . ($pay->installments > 1 ? " ({$pay->installments}x)" : ''),
                        'pet_name' => $inv->pet?->name,
                        'branch_name' => $inv->branch?->name,
                        'status' => $pay->status,
                        'amount' => (float) $pay->amount,
                        'paid_amount' => (float) $pay->amount,
                        'signed_display' => (float) $pay->amount,
                        'payment_method' => $pay->method,
                        'url' => route('invoices.show', $inv->id),
                        'items_count' => 0,
                    ]);
                }
            }
        }

        if ($entryType === null || $entryType === 'refunds') {
            foreach ($invoices as $inv) {
                foreach ($inv->refunds as $ref) {
                    $timeline->push([
                        'kind' => 'refund',
                        'kind_label' => 'Estorno / Devolução',
                        'date' => $ref->refunded_at ?? $ref->created_at,
                        'reference' => $inv->invoice_number,
                        'description' => $ref->reason,
                        'pet_name' => $inv->pet?->name,
                        'branch_name' => $inv->branch?->name,
                        'status' => $ref->type,
                        'amount' => (float) $ref->total_refunded,
                        'paid_amount' => 0.0,
                        'signed_display' => (float) $ref->total_refunded,
                        'payment_method' => null,
                        'url' => route('invoices.show', $inv->id),
                        'items_count' => 0,
                    ]);
                }
            }
        }

        if (($entryType === null || $entryType === 'account_entries') && $categoryId === null) {
            foreach ($ledgerEntries as $entry) {
                if ($status !== null && !in_array($status, ['all', 'confirmed', 'paid'], true)) {
                    continue;
                }
                $timeline->push([
                    'kind' => 'account_entry',
                    'kind_label' => $entry->typeLabel(),
                    'date' => $entry->occurred_at ?? $entry->created_at,
                    'reference' => $entry->invoice?->invoice_number ?? "CC-#{$entry->id}",
                    'description' => $entry->description . ($entry->justification ? " — {$entry->justification}" : ''),
                    'pet_name' => $entry->pet?->name,
                    'branch_name' => $entry->branch?->name,
                    'status' => $entry->direction,
                    'amount' => (float) $entry->amount,
                    'paid_amount' => 0.0,
                    'signed_display' => (float) $entry->signed_amount,
                    'balance_after' => (float) $entry->balance_after,
                    'payment_method' => $entry->payment_method,
                    'url' => $entry->invoice_id ? route('invoices.show', $entry->invoice_id) : null,
                    'items_count' => 0,
                ]);
            }
        }

        /** @var Collection $sortedTimeline */
        $sortedTimeline = $timeline
            ->sortByDesc(fn (array $row) => $row['date'] instanceof Carbon ? $row['date']->timestamp : strtotime((string) $row['date']))
            ->values();

        // 4. Totais do período filtrado + posição oficial derivada da conta-corrente
        $filteredBilled = round((float) $invoices->whereNotIn('status', ['cancelled'])->sum('total'), 2);
        $filteredPaid = round((float) $invoices->whereIn('status', ['paid', 'partially_paid'])->sum(function (Invoice $inv) {
            $fromPayments = (float) $inv->payments->where('status', InvoicePayment::STATUS_CONFIRMED)->sum('amount');
            return $fromPayments > 0 ? $fromPayments : ($inv->status === 'paid' ? (float) $inv->total : 0.0);
        }), 2);
        $filteredRefunded = round((float) $invoices->sum('refunded_amount'), 2);
        $filteredOpen = round((float) $invoices->whereIn('status', ['pending', 'partially_paid', 'overdue'])->sum(function (Invoice $inv) {
            $paid = (float) $inv->payments->where('status', InvoicePayment::STATUS_CONFIRMED)->sum('amount');
            return max(0, (float) $inv->total - $paid);
        }), 2);

        $accountSummary = $this->accountService->getSummary($tutor, $branchId);

        return [
            'account' => $accountSummary,
            'filtered' => [
                'billed' => $filteredBilled,
                'paid' => $filteredPaid,
                'refunded' => $filteredRefunded,
                'open' => $filteredOpen,
                'invoices_count' => $invoices->count(),
                'entries_count' => $ledgerEntries->count(),
            ],
            'invoices' => $invoices,
            'ledger_entries' => $ledgerEntries,
            'timeline' => $sortedTimeline,
        ];
    }
}
