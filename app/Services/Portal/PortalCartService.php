<?php

namespace App\Services\Portal;

use App\Models\OnlineOrder;
use App\Models\Pet;
use App\Models\PortalCartItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tutor;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineOrderService;
use App\Services\OnlineOrders\OnlineReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PortalCartService
{
    public function __construct(
        protected OnlineCatalogService $catalog,
        protected OnlineOrderService $orderService,
        protected OnlineOrderConfigService $config,
        protected OnlineReservationService $reservations,
        protected OnlineOrderNotificationService $notifier,
        protected TutorPortalAuditLogger $audit
    ) {}

    protected bool $skipExpireInBatch = false;

    public function runWithoutPerItemExpire(callable $callback): mixed
    {
        $prev = $this->skipExpireInBatch;
        $this->skipExpireInBatch = true;
        try {
            return $callback();
        } finally {
            $this->skipExpireInBatch = $prev;
        }
    }

    public function addProduct(Tutor $tutor, int $productId, float $quantity = 1.0, string $pricingMode = 'unit'): PortalCartItem
    {
        if (!$this->skipExpireInBatch) {
            $this->reservations->expireStaleOrders($this->notifier);
        }

        $product = Product::query()->availableOnline()->find($productId);
        if (!$product) {
            throw ValidationException::withMessages([
                'product_id' => 'Este produto não está disponível para compra online.',
            ]);
        }

        if ($product->expiration_date && $product->expiration_date->lt(today())) {
            throw ValidationException::withMessages([
                'product_id' => 'Este produto está indisponível no momento.',
            ]);
        }

        $pricing = $this->catalog->resolveProductPricing($product, 1.0, $pricingMode);
        if ($pricing['unit_price'] <= 0) {
            throw ValidationException::withMessages([
                'product_id' => 'Produto sem preço de venda configurado.',
            ]);
        }

        $availableStock = $this->catalog->getAvailableStock($product);
        $existingQuery = PortalCartItem::where('tutor_id', $tutor->id)
            ->where('item_type', 'product')
            ->where('product_id', $product->id)
            ->where('pricing_mode', $pricing['pricing_mode']);

        if (DB::transactionLevel() > 0) {
            $existingQuery->lockForUpdate();
        }

        $existing = $existingQuery->first();

        $targetQty = round(($existing ? (float) $existing->quantity : 0.0) + $quantity, 3);

        if ($targetQty > $availableStock) {
            throw ValidationException::withMessages([
                'quantity' => "Quantidade solicitada excede o estoque disponível ({$availableStock}).",
            ]);
        }

        if ($existing) {
            $existing->forceFill(['quantity' => $targetQty])->save();
            return $existing->fresh();
        }

        return PortalCartItem::create([
            'tutor_id' => $tutor->id,
            'item_type' => 'product',
            'product_id' => $product->id,
            'quantity' => $targetQty,
            'pricing_mode' => $pricing['pricing_mode'],
        ]);
    }

    public function addService(
        Tutor $tutor,
        int $serviceId,
        int $petId,
        string $scheduledDate,
        string $scheduledTime,
        ?int $professionalId = null
    ): PortalCartItem {
        $service = Service::query()->availableOnline()->find($serviceId);
        if (!$service) {
            throw ValidationException::withMessages([
                'service_id' => 'Este serviço não está disponível para agendamento online.',
            ]);
        }

        $pet = $tutor->pets()->where('pets.id', $petId)->where('pets.is_active', true)->first();
        if (!$pet) {
            throw ValidationException::withMessages([
                'pet_id' => 'Selecione um pet válido do seu cadastro.',
            ]);
        }

        $pricing = $this->catalog->resolveServicePricing($service, $pet);
        if ($pricing['unit_price'] <= 0) {
            throw ValidationException::withMessages([
                'service_id' => 'Serviço sem valor configurado para este pet.',
            ]);
        }

        return PortalCartItem::create([
            'tutor_id' => $tutor->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'pet_id' => $pet->id,
            'quantity' => 1,
            'pricing_mode' => 'unit',
            'scheduled_date' => $scheduledDate,
            'scheduled_time' => $scheduledTime,
            'professional_id' => $professionalId,
        ]);
    }

    public function updateQuantity(Tutor $tutor, PortalCartItem $item, float $quantity): PortalCartItem
    {
        if ((int) $item->tutor_id !== (int) $tutor->id) {
            abort(404);
        }

        if ($item->item_type !== 'product' || !$item->product) {
            throw ValidationException::withMessages([
                'quantity' => 'Serviços agendados possuem quantidade fixa (1).',
            ]);
        }

        $this->reservations->expireStaleOrders($this->notifier);
        $available = $this->catalog->getAvailableStock($item->product);

        if ($quantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => "Estoque disponível para {$item->product->name}: {$available}.",
            ]);
        }

        $item->forceFill(['quantity' => round($quantity, 3)])->save();

        return $item->fresh();
    }

    public function removeItem(Tutor $tutor, PortalCartItem $item): void
    {
        if ((int) $item->tutor_id !== (int) $tutor->id) {
            abort(404);
        }

        $item->delete();
    }

    public function clear(Tutor $tutor): void
    {
        PortalCartItem::where('tutor_id', $tutor->id)->delete();
    }

    public function countItems(Tutor $tutor): int
    {
        return PortalCartItem::where('tutor_id', $tutor->id)->count();
    }

    /**
     * Recalcula TODOS os preços, estoque e taxa de entrega exclusivamente no servidor.
     *
     * @return array{items: array<int, array<string, mixed>>, subtotal: float, delivery_fee: float, total: float, has_unavailable: bool, has_products: bool, has_services: bool}
     */
    public function summarize(Tutor $tutor, ?int $branchId = null, string $fulfillmentType = OnlineOrder::FULFILLMENT_PICKUP): array
    {
        $this->reservations->expireStaleOrders($this->notifier, true);

        $rows = PortalCartItem::with(['product', 'service.priceTiers', 'pet', 'professional'])
            ->where('tutor_id', $tutor->id)
            ->orderBy('id')
            ->get();

        $productIds = $rows->where('item_type', 'product')->pluck('product_id')->filter()->unique()->values()->all();
        $reservedByProduct = $this->catalog->getReservedQuantitiesByProductIds($productIds);

        $items = [];
        $subtotal = 0.0;
        $hasUnavailable = false;
        $hasProducts = false;
        $hasServices = false;

        foreach ($rows as $row) {
            if ($row->item_type === 'product') {
                $hasProducts = true;
                $product = $row->product;
                $isAvailable = $product !== null
                    && $product->is_active
                    && $product->available_online
                    && (!$product->expiration_date || $product->expiration_date->gte(today()));

                $availableStock = $product
                    ? max(0.0, round((float) $product->stock - (float) ($reservedByProduct[$product->id] ?? 0.0), 3))
                    : 0.0;
                $qty = (float) $row->quantity;
                $issue = null;

                if (!$isAvailable) {
                    $issue = 'Produto indisponível para venda online.';
                    $hasUnavailable = true;
                } elseif ($qty > $availableStock) {
                    $issue = "Estoque insuficiente (disponível: {$availableStock}).";
                    $hasUnavailable = true;
                }

                $pricing = $product
                    ? $this->catalog->resolveProductPricing($product, $qty, (string) ($row->pricing_mode ?: 'unit'))
                    : ['unit_price' => 0.0, 'subtotal' => 0.0, 'unit' => 'un'];

                $subtotal += (float) $pricing['subtotal'];

                $items[] = [
                    'id' => $row->id,
                    'item_type' => 'product',
                    'product_id' => $row->product_id,
                    'name' => $product?->name ?? 'Produto removido',
                    'quantity' => $qty,
                    'unit' => $pricing['unit'],
                    'unit_price' => (float) $pricing['unit_price'],
                    'subtotal' => (float) $pricing['subtotal'],
                    'available_stock' => $availableStock,
                    'issue' => $issue,
                ];
            } else {
                $hasServices = true;
                $service = $row->service;
                $isAvailable = $service !== null && $service->is_active && $service->available_online;
                $issue = $isAvailable ? null : 'Serviço indisponível para agendamento online.';
                if (!$isAvailable) {
                    $hasUnavailable = true;
                }

                $pricing = $service
                    ? $this->catalog->resolveServicePricing($service, $row->pet)
                    : ['unit_price' => 0.0, 'duration_minutes' => 30];

                $subtotal += (float) $pricing['unit_price'];

                $items[] = [
                    'id' => $row->id,
                    'item_type' => 'service',
                    'service_id' => $row->service_id,
                    'name' => $service?->name ?? 'Serviço removido',
                    'pet_name' => $row->pet?->name,
                    'scheduled_date' => $row->scheduled_date?->format('d/m/Y'),
                    'scheduled_time' => $row->scheduled_time,
                    'quantity' => 1,
                    'unit' => 'serviço',
                    'unit_price' => (float) $pricing['unit_price'],
                    'subtotal' => (float) $pricing['unit_price'],
                    'issue' => $issue,
                ];
            }
        }

        $subtotal = round($subtotal, 2);
        $deliveryFee = ($fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY && $hasProducts)
            ? round($this->config->getDeliveryFee(), 2)
            : 0.0;

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total' => round($subtotal + $deliveryFee, 2),
            'has_unavailable' => $hasUnavailable,
            'has_products' => $hasProducts,
            'has_services' => $hasServices,
        ];
    }

    /**
     * Finaliza o pedido delegando ao OnlineOrderService (recalcula preços no servidor,
     * reserva estoque e horários por 30 min, gera Invoice única e PIX dinâmico) e limpa o carrinho.
     */
    public function checkout(Tutor $tutor, int $branchId, array $data, ?string $ip = null): OnlineOrder
    {
        $cartItems = PortalCartItem::where('tutor_id', $tutor->id)->orderBy('id')->get();
        if ($cartItems->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Seu carrinho está vazio. Adicione produtos ou serviços antes de finalizar.',
            ]);
        }

        $payloadItems = $cartItems->map(function (PortalCartItem $item) {
            if ($item->item_type === 'product') {
                return [
                    'item_type' => 'product',
                    'product_id' => $item->product_id,
                    'quantity' => (float) $item->quantity,
                    'pricing_mode' => $item->pricing_mode ?: 'unit',
                ];
            }

            return [
                'item_type' => 'service',
                'service_id' => $item->service_id,
                'pet_id' => $item->pet_id,
                'quantity' => 1,
                'scheduled_date' => $item->scheduled_date?->toDateString(),
                'scheduled_time' => $item->scheduled_time,
                'professional_id' => $item->professional_id,
            ];
        })->all();

        $orderPayload = [
            'pet_id' => $data['pet_id'] ?? $cartItems->firstWhere('pet_id', '!=', null)?->pet_id,
            'fulfillment_type' => (string) ($data['fulfillment_type'] ?? OnlineOrder::FULFILLMENT_PICKUP),
            'delivery_address' => $data['delivery_address'] ?? null,
            'delivery_notes' => $data['delivery_notes'] ?? null,
            'notes' => $data['notes'] ?? null,
            'items' => $payloadItems,
        ];

        try {
            $order = $this->orderService->createOrder($tutor, $branchId, $orderPayload, 'portal');
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages([
                'checkout' => $e->getMessage(),
            ]);
        }

        $this->clear($tutor);

        $this->audit->log('portal_order_created', $tutor, [
            'online_order_id' => $order->id,
            'order_number' => $order->order_number,
            'total' => (float) $order->total,
            'status' => $order->status,
            'fulfillment_type' => $order->fulfillment_type,
        ], $ip);

        app(PortalNotificationService::class)->notify(
            $tutor,
            \App\Models\TutorNotification::CATEGORY_ORDER,
            'Pedido #' . $order->order_number . ' recebido',
            'Seu pedido no valor de R$ ' . number_format((float) $order->total, 2, ',', '.') . ' foi registrado (' . $order->statusLabel() . ').',
            [
                'action_url' => route('portal.orders.show', $order->id),
                'action_label' => 'Acompanhar pedido',
                'idempotency_key' => "order_created:{$order->id}",
            ]
        );

        return $order;
    }
}
