<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\OnlineAccessToken;
use App\Models\OnlineOrder;
use App\Models\Tutor;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineOrderService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnlineOrderController extends Controller
{
    public function __construct(
        private readonly OnlineOrderService $orderService,
        private readonly OnlineReservationService $reservationService,
        private readonly OnlineOrderConfigService $config,
        private readonly OnlineOrderNotificationService $notifier,
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request)
    {
        $this->reservationService->expireStaleOrders($this->notifier);

        $query = $this->buildFilteredQuery($request);
        $orders = $query->paginate(20)->withQueryString();

        $summary = $this->buildSummary();
        $branches = Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
        $tutors = Tutor::orderBy('name')->limit(200)->get(['id', 'name', 'phone']);
        $dynamicGateway = $this->paymentService->getActiveDynamicPixGateway();

        return view('online-orders.index', [
            'orders' => $orders,
            'summary' => $summary,
            'branches' => $branches,
            'tutors' => $tutors,
            'statusLabels' => OnlineOrder::statusLabels(),
            'dynamicGateway' => $dynamicGateway,
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $this->reservationService->expireStaleOrders($this->notifier);

        $latest = OnlineOrder::orderByDesc('updated_at')->first(['id', 'updated_at', 'status']);

        return response()->json([
            'summary' => $this->buildSummary(),
            'latest_id' => $latest?->id,
            'latest_updated_at' => $latest?->updated_at?->toIso8601String(),
            'server_time' => now()->format('H:i:s'),
        ]);
    }

    public function show(OnlineOrder $onlineOrder)
    {
        $this->reservationService->expireStaleOrders($this->notifier);
        $onlineOrder->refresh();

        $onlineOrder->load([
            'tutor',
            'pet',
            'branch',
            'invoice.items',
            'deliveryApprover',
            'items.product',
            'items.service',
            'items.pet',
            'items.appointment',
            'items.professional',
            'stockReservations',
            'slotReservations',
            'statusHistories.user',
            'notificationLogs',
        ]);

        return view('online-orders.show', [
            'order' => $onlineOrder,
            'allowedTransitions' => $onlineOrder->allowedNextStatuses(),
            'statusLabels' => OnlineOrder::statusLabels(),
            'dynamicGateway' => $this->paymentService->getActiveDynamicPixGateway($onlineOrder->branch_id),
        ]);
    }

    public function approveDelivery(Request $request, OnlineOrder $onlineOrder)
    {
        $validated = $request->validate([
            'delivery_fee' => 'nullable|numeric|min:0|max:9999',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $overrideFee = array_key_exists('delivery_fee', $validated) && $validated['delivery_fee'] !== null
                ? (float) $validated['delivery_fee']
                : null;

            $this->orderService->approveDelivery(
                $onlineOrder,
                $request->user(),
                $overrideFee,
                $validated['notes'] ?? null
            );

            return redirect()
                ->route('online-orders.show', $onlineOrder)
                ->with('success', 'Entrega aprovada! Reserva de 30 min criada, cobrança PIX gerada e tutor notificado via WhatsApp.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function rejectDelivery(Request $request, OnlineOrder $onlineOrder)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        try {
            $this->orderService->rejectDelivery($onlineOrder, $request->user(), $validated['reason']);

            return redirect()
                ->route('online-orders.show', $onlineOrder)
                ->with('success', 'Entrega não autorizada. Pedido cancelado e tutor notificado.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function transition(Request $request, OnlineOrder $onlineOrder)
    {
        $validated = $request->validate([
            'status' => 'required|string|max:40',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $updated = $this->orderService->transitionStatus(
                $onlineOrder,
                $validated['status'],
                $request->user(),
                $validated['notes'] ?? null
            );

            return redirect()
                ->route('online-orders.show', $updated)
                ->with('success', 'Status atualizado para "' . $updated->statusLabel() . '".');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function regularizeLate(Request $request, OnlineOrder $onlineOrder)
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $this->orderService->regularizeLatePayment($onlineOrder, $request->user(), $validated['notes'] ?? null);

            return redirect()
                ->route('online-orders.show', $onlineOrder)
                ->with('success', 'Pagamento atrasado regularizado com sucesso! Estoque e agenda efetivados.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function refundLate(Request $request, OnlineOrder $onlineOrder)
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $this->orderService->refundLatePayment($onlineOrder, $request->user(), $validated['reason'] ?? null);

            return redirect()
                ->route('online-orders.show', $onlineOrder)
                ->with('success', 'Solicitação de estorno registrada e pedido cancelado.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function generateLink(Request $request)
    {
        $validated = $request->validate([
            'tutor_id' => 'required|integer|exists:tutors,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'ttl_days' => 'nullable|integer|min:1|max:30',
        ]);

        $tutor = Tutor::with('pets')->findOrFail($validated['tutor_id']);
        $token = OnlineAccessToken::generateForTutor(
            $tutor,
            $tutor->pets->first(),
            $validated['branch_id'] ?? null,
            'admin_panel',
            (int) ($validated['ttl_days'] ?? 7)
        );

        $url = route('online-store.show', ['token' => $token->token]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'url' => $url,
                'tutor_name' => $tutor->name,
                'expires_at' => $token->expires_at?->format('d/m/Y H:i'),
            ]);
        }

        return back()->with('generated_online_link', $url)
            ->with('generated_online_tutor', $tutor->name);
    }

    public function searchTutors(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $digits = preg_replace('/\D+/', '', $q) ?? '';

        $tutors = Tutor::query()
            ->when($q !== '', function ($query) use ($q, $digits) {
                $like = '%' . $q . '%';
                $query->where(function ($sub) use ($like, $digits) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('phone_secondary', 'like', $like)
                        ->orWhere('email', 'like', $like);
                    if ($digits !== '') {
                        $sub->orWhere('cpf', 'like', '%' . $digits . '%');
                    }
                });
            })
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'phone', 'cpf']);

        return response()->json([
            'results' => $tutors->map(fn (Tutor $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'phone' => $t->phone,
                'text' => trim($t->name . ($t->phone ? ' — ' . $t->phone : '')),
            ])->values(),
        ]);
    }

    public function settings()
    {
        $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);

        return view('online-orders.settings', [
            'config' => $this->config->all(),
            'branches' => Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get(),
            'dynamicGateway' => $this->paymentService->getActiveDynamicPixGateway(),
            'ctaConfig' => [
                'enabled' => $ctaService->isEnabled(),
                'button_text' => $ctaService->buttonText(),
                'footer_text' => $ctaService->footerText(),
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'pickup_enabled' => 'nullable|boolean',
            'delivery_enabled' => 'nullable|boolean',
            'delivery_fee' => 'required|numeric|min:0|max:9999',
            'pickup_branch_ids' => 'nullable|array',
            'pickup_branch_ids.*' => 'integer|exists:branches,id',
            'delivery_branch_ids' => 'nullable|array',
            'delivery_branch_ids.*' => 'integer|exists:branches,id',
            'reservation_ttl_minutes' => 'required|integer|min:5|max:180',
            'business_hours_start' => 'required|date_format:H:i',
            'business_hours_end' => 'required|date_format:H:i',
            'slot_interval_minutes' => 'required|integer|min:15|max:120',
            'grooming_capacity' => 'required|integer|min:1|max:10',
            'notify_events' => 'nullable|array',
            'append_store_cta_default' => 'nullable|boolean',
            'store_cta_button_text' => 'nullable|string|max:25',
            'store_cta_footer_text' => 'nullable|string|max:60',
        ]);

        $this->config->save([
            'pickup_enabled' => $request->boolean('pickup_enabled'),
            'delivery_enabled' => $request->boolean('delivery_enabled'),
            'delivery_fee' => $validated['delivery_fee'],
            'pickup_branch_ids' => $validated['pickup_branch_ids'] ?? [],
            'delivery_branch_ids' => $validated['delivery_branch_ids'] ?? [],
            'reservation_ttl_minutes' => $validated['reservation_ttl_minutes'],
            'business_hours_start' => $validated['business_hours_start'],
            'business_hours_end' => $validated['business_hours_end'],
            'slot_interval_minutes' => $validated['slot_interval_minutes'],
            'grooming_capacity' => $validated['grooming_capacity'],
            'notify_events' => $validated['notify_events'] ?? [],
        ]);

        app(\App\Services\OnlineOrders\OnlineStoreCtaService::class)->saveSettings(
            $request->has('append_store_cta_default') ? $request->boolean('append_store_cta_default') : true,
            $validated['store_cta_button_text'] ?? null,
            $validated['store_cta_footer_text'] ?? null
        );

        return redirect()
            ->route('online-orders.settings')
            ->with('success', 'Configurações de Pedidos Online salvas com sucesso!');
    }

    private function buildFilteredQuery(Request $request)
    {
        $query = OnlineOrder::with(['tutor', 'pet', 'branch', 'invoice', 'items.pet'])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->query('branch_id'));
        }

        if ($request->filled('fulfillment_type')) {
            $query->where('fulfillment_type', $request->query('fulfillment_type'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->query('date_to'));
        }

        if ($request->filled('tutor')) {
            $term = '%' . trim((string) $request->query('tutor')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', $term)
                    ->orWhereHas('tutor', fn ($tq) => $tq->where('name', 'like', $term)->orWhere('phone', 'like', $term));
            });
        }

        return $query;
    }

    private function buildSummary(): array
    {
        return [
            'awaiting_delivery_review' => OnlineOrder::where('status', OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW)->count(),
            'awaiting_payment' => OnlineOrder::where('status', OnlineOrder::STATUS_AWAITING_PAYMENT)->count(),
            'active_operation' => OnlineOrder::whereIn('status', [
                OnlineOrder::STATUS_PAID,
                OnlineOrder::STATUS_IN_SERVICE,
                OnlineOrder::STATUS_PREPARING,
                OnlineOrder::STATUS_READY_FOR_PICKUP,
                OnlineOrder::STATUS_OUT_FOR_DELIVERY,
            ])->count(),
            'paid_late' => OnlineOrder::where('status', OnlineOrder::STATUS_PAID_LATE)->count(),
            'today_paid_total' => (float) OnlineOrder::whereNotNull('paid_at')
                ->whereIn('status', [
                    OnlineOrder::STATUS_PAID,
                    OnlineOrder::STATUS_IN_SERVICE,
                    OnlineOrder::STATUS_PREPARING,
                    OnlineOrder::STATUS_READY_FOR_PICKUP,
                    OnlineOrder::STATUS_OUT_FOR_DELIVERY,
                    OnlineOrder::STATUS_COMPLETED,
                ])
                ->whereDate('paid_at', now()->toDateString())
                ->sum('total'),
        ];
    }
}
