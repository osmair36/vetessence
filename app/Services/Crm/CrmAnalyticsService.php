<?php

namespace App\Services\Crm;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Tutor;
use App\Models\TutorAccountEntry;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Serviço de indicadores comerciais e segmentação CRM.
 * REGRA DE PRIVACIDADE: Nunca consulta nem expõe prontuários, exames, prescrições ou diagnósticos clínicos.
 */
class CrmAnalyticsService
{
    public const DEFAULT_INACTIVE_DAYS = 90;

    public function __construct(
        private readonly TutorAccountService $accountService
    ) {}

    /**
     * Indicadores comerciais consolidados de um tutor específico (sem dados clínicos).
     */
    public function getTutorIndicators(Tutor $tutor, ?int $branchId = null, ?Carbon $periodStart = null, ?Carbon $periodEnd = null): array
    {
        $paidQuery = Invoice::withoutBranch()
            ->where('tutor_id', $tutor->id)
            ->where('status', 'paid');

        if ($branchId !== null) {
            $paidQuery->where('branch_id', $branchId);
        }

        $paidInvoices = (clone $paidQuery)
            ->orderBy('paid_at')
            ->get(['id', 'total', 'refunded_amount', 'paid_at', 'created_at']);

        $paidCount = $paidInvoices->count();
        $totalSpent = round((float) $paidInvoices->sum(fn ($inv) => max(0, (float) $inv->total - (float) ($inv->refunded_amount ?? 0))), 2);
        $avgTicket = $paidCount > 0 ? round($totalSpent / $paidCount, 2) : 0.0;

        $periodStart ??= now()->subDays(90)->startOfDay();
        $periodEnd ??= now()->endOfDay();

        $periodSpent = round((float) $paidInvoices->filter(function ($inv) use ($periodStart, $periodEnd) {
            $dt = $inv->paid_at ?? $inv->created_at;
            return $dt && $dt->between($periodStart, $periodEnd);
        })->sum(fn ($inv) => max(0, (float) $inv->total - (float) ($inv->refunded_amount ?? 0))), 2);

        $lastPurchaseDate = $paidInvoices->last()?->paid_at ?? $paidInvoices->last()?->created_at;

        // Frequência média entre compras (em dias)
        $avgDaysBetween = null;
        if ($paidCount >= 2) {
            $firstDate = $paidInvoices->first()->paid_at ?? $paidInvoices->first()->created_at;
            if ($firstDate && $lastPurchaseDate) {
                $avgDaysBetween = round($firstDate->diffInDays($lastPurchaseDate) / ($paidCount - 1), 1);
            }
        }

        // Última visita comercial via pets do tutor (apenas data de agendamento — zero dado clínico)
        $petIds = $tutor->pets()->pluck('pets.id');
        $lastVisitDate = null;
        if ($petIds->isNotEmpty()) {
            $lastVisitQuery = Appointment::withoutBranch()
                ->whereIn('pet_id', $petIds)
                ->whereIn('status', ['completed', 'in_progress', 'confirmed', 'scheduled']);
            if ($branchId !== null) {
                $lastVisitQuery->where('branch_id', $branchId);
            }
            $lastVisitDate = $lastVisitQuery->max('date');
        }

        // Pendências financeiras
        $openInvoicesQuery = Invoice::withoutBranch()
            ->where('tutor_id', $tutor->id)
            ->whereIn('status', ['pending', 'partially_paid', 'overdue']);
        if ($branchId !== null) {
            $openInvoicesQuery->where('branch_id', $branchId);
        }
        $openCount = (clone $openInvoicesQuery)->count();
        $overdueCount = (clone $openInvoicesQuery)->where(function ($q) {
            $q->where('status', 'overdue')->orWhereDate('due_date', '<', today());
        })->count();

        // Top produtos e top serviços contratados (somente descrições comerciais de fatura)
        $invoiceIds = $paidInvoices->pluck('id');
        $topProducts = collect();
        $topServices = collect();

        if ($invoiceIds->isNotEmpty()) {
            $topProducts = InvoiceItem::withoutBranch()
                ->whereIn('invoice_id', $invoiceIds)
                ->whereNotNull('product_id')
                ->selectRaw('product_id, MAX(description) as name, SUM(quantity) as qty_total, SUM(total) as revenue_total')
                ->groupBy('product_id')
                ->orderByDesc('qty_total')
                ->limit(5)
                ->get();

            $topServices = InvoiceItem::withoutBranch()
                ->whereIn('invoice_id', $invoiceIds)
                ->whereNotNull('service_id')
                ->selectRaw('service_id, MAX(description) as name, SUM(quantity) as qty_total, SUM(total) as revenue_total')
                ->groupBy('service_id')
                ->orderByDesc('qty_total')
                ->limit(5)
                ->get();
        }

        $daysSinceLastPurchase = $lastPurchaseDate ? (int) $lastPurchaseDate->diffInDays(now()) : null;
        $statusCommercial = $this->classifyCommercialStatus($paidCount, $daysSinceLastPurchase);
        $accountSummary = $this->accountService->getSummary($tutor, $branchId);

        return [
            'total_spent' => $totalSpent,
            'period_spent' => $periodSpent,
            'average_ticket' => $avgTicket,
            'paid_invoices_count' => $paidCount,
            'last_purchase_at' => $lastPurchaseDate,
            'days_since_last_purchase' => $daysSinceLastPurchase,
            'last_visit_at' => $lastVisitDate ? Carbon::parse($lastVisitDate) : null,
            'avg_days_between_purchases' => $avgDaysBetween,
            'open_invoices_count' => $openCount,
            'overdue_invoices_count' => $overdueCount,
            'open_invoices_amount' => $accountSummary['open_invoices_amount'],
            'account_balance' => $accountSummary['balance'],
            'available_credit' => $accountSummary['available_credit'],
            'debit_owed' => $accountSummary['debit_owed'],
            'commercial_status' => $statusCommercial,
            'commercial_status_label' => $this->statusLabel($statusCommercial),
            'top_products' => $topProducts,
            'top_services' => $topServices,
            'consents' => [
                'whatsapp_opt_in' => $tutor->whatsapp_opt_in,
                'notify_whatsapp' => (bool) $tutor->notify_whatsapp,
                'notify_email' => (bool) $tutor->notify_email,
                'notify_sms' => (bool) $tutor->notify_sms,
                'portal_notify_marketing' => (bool) $tutor->portal_notify_marketing,
            ],
        ];
    }

    /**
     * Visão consolidada da carteira de tutores e segmentação comercial (sem disparo automático e sem dados clínicos).
     */
    public function getPortfolioData(array $filters = [], ?int $branchId = null, int $perPage = 20): array
    {
        $inactiveDays = max(1, (int) ($filters['inactive_days'] ?? self::DEFAULT_INACTIVE_DAYS));
        $cutoffDate = now()->subDays($inactiveDays);

        // 1. Agregados comerciais por tutor em queries leves (compatíveis SQLite + MySQL 8 ONLY_FULL_GROUP_BY)
        $paidAggQuery = DB::table('invoices')
            ->where('status', 'paid')
            ->whereNotNull('tutor_id');
        if ($branchId !== null) {
            $paidAggQuery->where('branch_id', $branchId);
        }
        $paidAgg = $paidAggQuery
            ->selectRaw('tutor_id, COUNT(*) as purchases_count, SUM(total - COALESCE(refunded_amount, 0)) as total_spent, MAX(COALESCE(paid_at, created_at)) as last_purchase_at')
            ->groupBy('tutor_id')
            ->get()
            ->keyBy('tutor_id');

        $openAggQuery = DB::table('invoices')
            ->whereIn('status', ['pending', 'partially_paid', 'overdue'])
            ->whereNotNull('tutor_id');
        if ($branchId !== null) {
            $openAggQuery->where('branch_id', $branchId);
        }
        $openAgg = $openAggQuery
            ->selectRaw('tutor_id, COUNT(*) as open_count, SUM(total) as open_total')
            ->groupBy('tutor_id')
            ->get()
            ->keyBy('tutor_id');

        $accountAggQuery = DB::table('tutor_account_entries');
        if ($branchId !== null) {
            $accountAggQuery->where('branch_id', $branchId);
        }
        $accountAgg = $accountAggQuery
            ->selectRaw('tutor_id, SUM(signed_amount) as balance')
            ->groupBy('tutor_id')
            ->get()
            ->keyBy('tutor_id');

        // 2. Carregar tutores respeitando filial (se escopado)
        $tutorsQuery = Tutor::query()
            ->select([
                'id', 'name', 'user_id', 'phone', 'email', 'cpf', 'created_at_branch_id',
                'whatsapp_opt_in', 'notify_whatsapp', 'notify_email', 'notify_sms',
                'portal_notify_marketing', 'created_at',
            ])
            ->with(['user:id,name'])
            ->withCount('pets')
            ->orderBy('name');

        if ($branchId !== null) {
            $branchTutorIds = collect()
                ->merge($paidAgg->keys())
                ->merge($openAgg->keys())
                ->merge($accountAgg->keys())
                ->unique()
                ->values();

            $tutorsQuery->where(function ($q) use ($branchId, $branchTutorIds) {
                $q->where('created_at_branch_id', $branchId);
                if ($branchTutorIds->isNotEmpty()) {
                    $q->orWhereIn('id', $branchTutorIds);
                }
            });
        }

        $allTutors = $tutorsQuery->get();

        // 3. Enriquecer cada tutor com seus indicadores comerciais derivados
        $enriched = $allTutors->map(function (Tutor $tutor) use ($paidAgg, $openAgg, $accountAgg, $inactiveDays) {
            $p = $paidAgg->get($tutor->id);
            $o = $openAgg->get($tutor->id);
            $a = $accountAgg->get($tutor->id);

            $purchases = (int) ($p->purchases_count ?? 0);
            $totalSpent = round((float) ($p->total_spent ?? 0), 2);
            $avgTicket = $purchases > 0 ? round($totalSpent / $purchases, 2) : 0.0;
            $lastPurchase = !empty($p->last_purchase_at) ? Carbon::parse($p->last_purchase_at) : null;
            $daysSince = $lastPurchase ? (int) $lastPurchase->diffInDays(now()) : null;
            $openCount = (int) ($o->open_count ?? 0);
            $openTotal = round((float) ($o->open_total ?? 0), 2);
            $balance = round((float) ($a->balance ?? 0), 2);
            $status = $this->classifyCommercialStatus($purchases, $daysSince, $inactiveDays);

            return [
                'tutor' => $tutor,
                'id' => $tutor->id,
                'name' => $tutor->name,
                'phone' => $tutor->phone,
                'email' => $tutor->email,
                'pets_count' => (int) $tutor->pets_count,
                'purchases_count' => $purchases,
                'total_spent' => $totalSpent,
                'average_ticket' => $avgTicket,
                'last_purchase_at' => $lastPurchase,
                'days_since_last_purchase' => $daysSince,
                'open_invoices_count' => $openCount,
                'open_invoices_amount' => $openTotal,
                'account_balance' => $balance,
                'available_credit' => max(0, $balance),
                'debit_owed' => max(0, -$balance),
                'commercial_status' => $status,
                'commercial_status_label' => $this->statusLabel($status),
                'whatsapp_opt_in' => $tutor->whatsapp_opt_in === true,
                'notify_email' => (bool) $tutor->notify_email,
                'notify_sms' => (bool) $tutor->notify_sms,
                'portal_notify_marketing' => (bool) $tutor->portal_notify_marketing,
            ];
        });

        // 4. KPIs globais da carteira (antes de filtros de busca/segmento)
        $kpis = [
            'total_tutors' => $enriched->count(),
            'recurring_count' => $enriched->where('commercial_status', 'ativo_recorrente')->count(),
            'inactive_count' => $enriched->where('commercial_status', 'inativo')->count(),
            'with_pending_count' => $enriched->filter(fn ($r) => $r['open_invoices_count'] > 0 || $r['debit_owed'] > 0)->count(),
            'total_open_amount' => round((float) $enriched->sum('open_invoices_amount'), 2),
            'total_credit_balance' => round((float) $enriched->sum('available_credit'), 2),
            'total_debit_balance' => round((float) $enriched->sum('debit_owed'), 2),
            'whatsapp_opt_in_count' => $enriched->where('whatsapp_opt_in', true)->count(),
            'inactive_days_threshold' => $inactiveDays,
        ];

        // 5. Aplicar filtros comerciais / de segmentação
        $filtered = $this->applySegmentFilters($enriched, $filters, $cutoffDate);

        // Ordenação
        $sortBy = (string) ($filters['sort'] ?? 'total_spent_desc');
        $filtered = match ($sortBy) {
            'name_asc' => $filtered->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
            'last_purchase_desc' => $filtered->sortByDesc(fn ($r) => $r['last_purchase_at']?->timestamp ?? 0),
            'open_desc' => $filtered->sortByDesc(fn ($r) => $r['open_invoices_amount'] + $r['debit_owed']),
            'credit_desc' => $filtered->sortByDesc('available_credit'),
            default => $filtered->sortByDesc('total_spent'),
        };

        $filtered = $filtered->values();

        // Paginação manual
        $page = max(1, (int) ($filters['page'] ?? request()->input('page', 1)));
        $paginator = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return [
            'kpis' => $kpis,
            'rows' => $paginator,
            'matching_count' => $filtered->count(),
            'matching_collection' => $filtered,
        ];
    }

    private function applySegmentFilters(Collection $rows, array $filters, Carbon $cutoffDate): Collection
    {
        return $rows->filter(function (array $row) use ($filters, $cutoffDate) {
            if (!empty($filters['search'])) {
                $needle = mb_strtolower(trim((string) $filters['search']));
                $hay = mb_strtolower(($row['name'] ?? '') . ' ' . ($row['phone'] ?? '') . ' ' . ($row['email'] ?? ''));
                if (!str_contains($hay, $needle)) {
                    return false;
                }
            }

            if (!empty($filters['status']) && $filters['status'] !== 'all') {
                if ($row['commercial_status'] !== $filters['status']) {
                    return false;
                }
            }

            if (isset($filters['min_total_spent']) && $filters['min_total_spent'] !== '' && $filters['min_total_spent'] !== null) {
                if ($row['total_spent'] < (float) $filters['min_total_spent']) {
                    return false;
                }
            }

            if (isset($filters['max_total_spent']) && $filters['max_total_spent'] !== '' && $filters['max_total_spent'] !== null) {
                if ($row['total_spent'] > (float) $filters['max_total_spent']) {
                    return false;
                }
            }

            if (!empty($filters['min_purchases'])) {
                if ($row['purchases_count'] < (int) $filters['min_purchases']) {
                    return false;
                }
            }

            if (!empty($filters['only_inactive'])) {
                if ($row['last_purchase_at'] === null || $row['last_purchase_at']->gt($cutoffDate)) {
                    return false;
                }
            }

            if (!empty($filters['only_recurring'])) {
                if ($row['commercial_status'] !== 'ativo_recorrente') {
                    return false;
                }
            }

            if (!empty($filters['has_open_balance'])) {
                if ($row['open_invoices_count'] <= 0 && $row['debit_owed'] <= 0) {
                    return false;
                }
            }

            if (!empty($filters['has_credit'])) {
                if ($row['available_credit'] <= 0) {
                    return false;
                }
            }

            if (!empty($filters['only_whatsapp_opt_in'])) {
                if (!$row['whatsapp_opt_in']) {
                    return false;
                }
            }

            if (!empty($filters['only_email_opt_in'])) {
                if (!$row['notify_email'] || empty($row['email'])) {
                    return false;
                }
            }

            if (!empty($filters['only_marketing_opt_in'])) {
                if (!$row['portal_notify_marketing']) {
                    return false;
                }
            }

            return true;
        });
    }

    private function classifyCommercialStatus(int $purchasesCount, ?int $daysSinceLastPurchase, int $inactiveDays = self::DEFAULT_INACTIVE_DAYS): string
    {
        if ($purchasesCount === 0 || $daysSinceLastPurchase === null) {
            return 'sem_compras';
        }
        if ($daysSinceLastPurchase > $inactiveDays) {
            return 'inativo';
        }
        if ($daysSinceLastPurchase > (int) round($inactiveDays * 0.66)) {
            return 'em_risco';
        }

        return $purchasesCount >= 2 ? 'ativo_recorrente' : 'ativo';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'ativo_recorrente' => 'Recorrente',
            'ativo' => 'Ativo',
            'em_risco' => 'Em atenção',
            'inativo' => 'Inativo',
            default => 'Sem compras',
        };
    }
}
