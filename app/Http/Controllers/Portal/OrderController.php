<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineOrderService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\Portal\TutorPortalAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(
        protected OnlineReservationService $reservations,
        protected OnlineOrderNotificationService $notifier,
        protected OnlineOrderService $orderService,
        protected TutorPortalAuditLogger $audit
    ) {}

    public function index()
    {
        $tutor = Auth::guard('tutor')->user();
        $this->reservations->expireStaleOrders($this->notifier);

        $orders = OnlineOrder::with(['branch', 'items', 'invoice'])
            ->where('tutor_id', $tutor->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15);

        return view('portal.orders.index', compact('orders'));
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $this->reservations->expireStaleOrders($this->notifier);

        $order = OnlineOrder::with([
            'branch',
            'items.pet',
            'items.appointment',
            'invoice',
            'statusHistories',
        ])->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $order), 404);

        $canCancel = Gate::forUser($tutor)->allows('cancel', $order);

        return view('portal.orders.show', compact('order', 'canCancel'));
    }

    public function statusJson($id): JsonResponse
    {
        $tutor = Auth::guard('tutor')->user();
        $this->reservations->expireStaleOrders($this->notifier);

        $order = OnlineOrder::with('invoice')->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $order), 404);

        return response()->json([
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'is_paid' => $order->isPaid(),
            'invoice_status' => $order->invoice?->status,
            'pix_expires_at' => $order->pix_expires_at?->toIso8601String(),
        ]);
    }

    public function cancel(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $order = OnlineOrder::findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $order), 404);
        abort_unless(Gate::forUser($tutor)->allows('cancel', $order), 422);

        $reason = trim((string) $request->input('reason', 'Cancelado pelo tutor no Portal'));
        $this->orderService->transitionStatus($order, OnlineOrder::STATUS_CANCELLED, null, $reason);

        $this->audit->log('portal_order_cancelled', $tutor, [
            'online_order_id' => $order->id,
            'order_number' => $order->order_number,
            'reason' => $reason,
        ], $request->ip());

        return redirect()
            ->route('portal.orders.show', $order->id)
            ->with('status', 'Pedido cancelado com sucesso.');
    }
}
