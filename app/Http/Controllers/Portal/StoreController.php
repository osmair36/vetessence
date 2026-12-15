<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\PortalCartItem;
use App\Models\Service;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\OnlineOrders\OnlineScheduleService;
use App\Services\Portal\PortalCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class StoreController extends Controller
{
    public function __construct(
        protected OnlineCatalogService $catalog,
        protected OnlineScheduleService $schedule,
        protected OnlineReservationService $reservations,
        protected OnlineOrderConfigService $config,
        protected OnlineOrderNotificationService $notifier,
        protected PortalCartService $cart
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $this->reservations->expireStaleOrders($this->notifier);

        $pets = $tutor->pets()->where('pets.is_active', true)->orderBy('pets.name')->get();
        $selectedPetId = $request->filled('pet_id') ? (int) $request->query('pet_id') : ($pets->first()?->id);
        $selectedPet = $pets->firstWhere('id', $selectedPetId) ?: $pets->first();

        $search = $request->filled('q') ? trim((string) $request->query('q')) : null;
        $categoryId = $request->filled('categoria') ? (int) $request->query('categoria') : null;
        $tab = (string) $request->query('aba', 'todos');

        $products = $this->catalog->getAvailableProducts($search, $categoryId);
        $services = $this->catalog->getAvailableServices($selectedPet, $search, $categoryId);
        $branches = Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
        $cartCount = $this->cart->countItems($tutor);

        return view('portal.store.index', compact(
            'products',
            'services',
            'pets',
            'selectedPet',
            'branches',
            'search',
            'categoryId',
            'tab',
            'cartCount'
        ));
    }

    public function slotsJson(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'date.date_format' => 'Informe uma data completa e válida.',
            'date.after_or_equal' => 'Escolha uma data a partir de hoje.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first() ?: 'Data inválida.',
                'slots' => [],
            ], 422);
        }

        $validated = $validator->validated();
        $year = (int) substr($validated['date'], 0, 4);
        if ($year < 2020 || $year > 2100) {
            return response()->json(['success' => false, 'message' => 'Informe um ano válido.', 'slots' => []], 422);
        }

        $this->reservations->expireStaleOrders($this->notifier);

        $service = Service::with('category')->where('id', $validated['service_id'])->availableOnline()->first();
        if (!$service) {
            return response()->json(['success' => false, 'message' => 'Serviço indisponível online.', 'slots' => []], 404);
        }

        $slots = $this->schedule->getAvailableSlots($service, (int) $validated['branch_id'], $validated['date']);

        return response()->json([
            'success' => true,
            'slots' => $slots,
        ]);
    }

    public function cart(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $branches = Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
        $defaultBranchId = (int) ($tutor->created_at_branch_id ?: ($branches->first()?->id ?? 0));
        $cfg = $this->config->all();

        $fulfillment = (string) $request->query('modalidade', OnlineOrder::FULFILLMENT_PICKUP);
        if (!in_array($fulfillment, [OnlineOrder::FULFILLMENT_PICKUP, OnlineOrder::FULFILLMENT_DELIVERY], true)) {
            $fulfillment = OnlineOrder::FULFILLMENT_PICKUP;
        }

        $summary = $this->cart->summarize($tutor, $defaultBranchId ?: null, $fulfillment);

        $savedAddress = collect([
            trim(($tutor->address ?? '') . ($tutor->number ? ', ' . $tutor->number : '')),
            $tutor->complement,
            $tutor->neighborhood,
            trim(($tutor->city ?? '') . ($tutor->state ? ' - ' . $tutor->state : '')),
            $tutor->zipcode ? 'CEP ' . $tutor->zipcode : null,
        ])->filter()->implode(' | ');

        return view('portal.store.cart', [
            'summary' => $summary,
            'branches' => $branches,
            'defaultBranchId' => $defaultBranchId,
            'config' => $cfg,
            'savedAddress' => $savedAddress,
            'fulfillment' => $fulfillment,
        ]);
    }

    public function addToCart(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();

        $validated = $request->validate([
            'item_type' => ['required', 'in:product,service'],
            'product_id' => ['required_if:item_type,product', 'nullable', 'integer'],
            'service_id' => ['required_if:item_type,service', 'nullable', 'integer'],
            'pet_id' => ['required_if:item_type,service', 'nullable', 'integer'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'pricing_mode' => ['nullable', 'in:unit,fractional'],
            'scheduled_date' => ['required_if:item_type,service', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'scheduled_time' => ['required_if:item_type,service', 'nullable', 'date_format:H:i'],
            'professional_id' => ['nullable', 'integer'],
        ]);

        if ($validated['item_type'] === 'product') {
            $this->cart->addProduct(
                $tutor,
                (int) $validated['product_id'],
                (float) ($validated['quantity'] ?? 1),
                (string) ($validated['pricing_mode'] ?? 'unit')
            );
        } else {
            $this->cart->addService(
                $tutor,
                (int) $validated['service_id'],
                (int) $validated['pet_id'],
                (string) $validated['scheduled_date'],
                (string) $validated['scheduled_time'],
                !empty($validated['professional_id']) ? (int) $validated['professional_id'] : null
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'cart_count' => $this->cart->countItems($tutor),
                'message' => 'Item adicionado ao carrinho!',
            ], 201);
        }

        return redirect()
            ->route('portal.cart.index')
            ->with('status', 'Item adicionado ao carrinho!');
    }

    public function updateCartItem(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $item = PortalCartItem::with('product')->findOrFail($id);

        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999'],
        ]);

        $this->cart->updateQuantity($tutor, $item, (float) $validated['quantity']);

        return redirect()
            ->route('portal.cart.index')
            ->with('status', 'Quantidade atualizada.');
    }

    public function removeCartItem($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $item = PortalCartItem::findOrFail($id);

        $this->cart->removeItem($tutor, $item);

        return redirect()
            ->route('portal.cart.index')
            ->with('status', 'Item removido do carrinho.');
    }

    public function checkout(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfillment_type' => ['required', 'in:pickup,delivery'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'delivery_notes' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = $this->cart->checkout($tutor, (int) $validated['branch_id'], $validated, $request->ip());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'redirect' => route('portal.orders.show', $order->id),
            ], 201);
        }

        return redirect()
            ->route('portal.orders.show', $order->id)
            ->with('status', 'Pedido #' . $order->order_number . ' criado com sucesso!');
    }
}
