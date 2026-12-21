<?php

namespace App\Services\OnlineOrders;

use App\Events\InvoicePaid;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlineOrderStatusHistory;
use App\Models\OnlineSlotReservation;
use App\Models\OnlineStockReservation;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tutor;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class OnlineOrderService
{
    public function __construct(
        private readonly OnlineCatalogService $catalogService,
        private readonly OnlineScheduleService $scheduleService,
        private readonly OnlineReservationService $reservationService,
        private readonly OnlineOrderConfigService $config,
        private readonly OnlineOrderNotificationService $notifier,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * Cria um pedido online misto (produtos e/ou serviços) recalculando TODOS os preços no servidor.
     *
     * @param  array{
     *   pet_id?:?int,
     *   fulfillment_type:string,
     *   delivery_address?:?string,
     *   delivery_notes?:?string,
     *   notes?:?string,
     *   items:array<int, array{
     *     item_type:string,
     *     product_id?:?int,
     *     service_id?:?int,
     *     pet_id?:?int,
     *     quantity?:float|int,
     *     pricing_mode?:string,
     *     scheduled_date?:?string,
     *     scheduled_time?:?string,
     *     professional_id?:?int
     *   }>
     * }  $payload
     */
    public function createOrder(Tutor $tutor, int $branchId, array $payload, string $origin = 'whatsapp'): OnlineOrder
    {
        // Executa expiração preguiçosa antes de consultar estoque/agenda
        $this->reservationService->expireStaleOrders($this->notifier);

        $branch = Branch::where('id', $branchId)->where('is_active', true)->first();
        if (!$branch) {
            throw new RuntimeException('Unidade selecionada não encontrada ou inativa.');
        }

        $fulfillmentType = $payload['fulfillment_type'] ?? OnlineOrder::FULFILLMENT_PICKUP;
        if (!in_array($fulfillmentType, [OnlineOrder::FULFILLMENT_PICKUP, OnlineOrder::FULFILLMENT_DELIVERY], true)) {
            throw new RuntimeException('Modalidade de recebimento inválida.');
        }

        if ($fulfillmentType === OnlineOrder::FULFILLMENT_PICKUP && !$this->config->isPickupEnabledForBranch($branch->id)) {
            throw new RuntimeException('A modalidade de retirada não está habilitada para esta unidade.');
        }

        if ($fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY && !$this->config->isDeliveryEnabledForBranch($branch->id)) {
            throw new RuntimeException('A modalidade de entrega não está autorizada para esta unidade.');
        }

        $deliveryAddress = trim((string) ($payload['delivery_address'] ?? ''));
        if ($fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY && $deliveryAddress === '') {
            throw new RuntimeException('Informe o endereço completo para entrega.');
        }

        $rawItems = $payload['items'] ?? [];
        if (empty($rawItems) || !is_array($rawItems)) {
            throw new RuntimeException('Adicione ao menos um produto ou serviço ao carrinho.');
        }

        $defaultPetId = !empty($payload['pet_id']) ? (int) $payload['pet_id'] : null;
        if ($defaultPetId) {
            $this->assertTutorOwnsPet($tutor, $defaultPetId);
        }

        // 1. Validar e recalcular todos os itens EXCLUSIVAMENTE no servidor (ignora preços/totais do navegador)
        $preparedItems = [];
        $subtotal = 0.0;

        foreach ($rawItems as $raw) {
            $type = $raw['item_type'] ?? '';

            if ($type === 'product') {
                $product = Product::find((int) ($raw['product_id'] ?? 0));
                if (!$product || !$product->is_active || !$product->available_online) {
                    throw new RuntimeException('Um dos produtos selecionados não está disponível para pedidos online.');
                }
                if ($product->expiration_date && $product->expiration_date->isPast()) {
                    throw new RuntimeException("O produto \"{$product->name}\" está fora da validade.");
                }

                $qty = round((float) ($raw['quantity'] ?? 0), 3);
                if ($qty <= 0) {
                    throw new RuntimeException("Quantidade inválida para o produto \"{$product->name}\".");
                }
                if (!$product->allows_fractional && floor($qty) != $qty) {
                    throw new RuntimeException("O produto \"{$product->name}\" não permite quantidade fracionada.");
                }

                $availableStock = $this->catalogService->getAvailableStock($product);
                if ($qty > $availableStock) {
                    throw new RuntimeException("Quantidade solicitada de \"{$product->name}\" excede o estoque disponível ({$availableStock}).");
                }

                $pricingMode = (string) ($raw['pricing_mode'] ?? 'unit');
                $pricing = $this->catalogService->resolveProductPricing($product, $qty, $pricingMode);
                if ($pricing['unit_price'] <= 0) {
                    throw new RuntimeException("O produto \"{$product->name}\" não possui preço de venda válido.");
                }

                $preparedItems[] = [
                    'item_type' => 'product',
                    'product_id' => $product->id,
                    'service_id' => null,
                    'pet_id' => $defaultPetId,
                    'description' => $product->name,
                    'unit' => $pricing['unit'],
                    'pricing_mode' => $pricing['pricing_mode'],
                    'quantity' => $qty,
                    'unit_price' => $pricing['unit_price'],
                    'subtotal' => $pricing['subtotal'],
                    'scheduled_date' => null,
                    'scheduled_time' => null,
                    'duration_minutes' => null,
                    'professional_id' => null,
                    'pricing_snapshot' => $pricing['snapshot'],
                ];
                $subtotal += $pricing['subtotal'];
                continue;
            }

            if ($type === 'service') {
                $service = Service::with('category')->find((int) ($raw['service_id'] ?? 0));
                if (!$service || !$service->is_active || !$service->available_online) {
                    throw new RuntimeException('Um dos serviços selecionados não está disponível para agendamento online.');
                }

                $itemPetId = !empty($raw['pet_id']) ? (int) $raw['pet_id'] : $defaultPetId;
                if (!$itemPetId) {
                    throw new RuntimeException("Selecione um pet para agendar o serviço \"{$service->name}\".");
                }
                $pet = $this->assertTutorOwnsPet($tutor, $itemPetId);

                $schedDate = trim((string) ($raw['scheduled_date'] ?? ''));
                $schedTime = substr(trim((string) ($raw['scheduled_time'] ?? '')), 0, 5);
                if ($schedDate === '' || $schedTime === '') {
                    throw new RuntimeException("Selecione data e horário para o serviço \"{$service->name}\".");
                }

                $preferredProfId = !empty($raw['professional_id']) ? (int) $raw['professional_id'] : null;
                $slotCheck = $this->scheduleService->checkSlotAvailability(
                    $service,
                    $branch->id,
                    $schedDate,
                    $schedTime,
                    $preferredProfId
                );

                if (!$slotCheck['available']) {
                    throw new RuntimeException($slotCheck['reason'] ?? "O horário selecionado para \"{$service->name}\" não está disponível.");
                }

                $pricing = $this->catalogService->resolveServicePricing($service, $pet);
                if ($pricing['unit_price'] <= 0) {
                    throw new RuntimeException("O serviço \"{$service->name}\" não possui preço válido configurado.");
                }

                $preparedItems[] = [
                    'item_type' => 'service',
                    'product_id' => null,
                    'service_id' => $service->id,
                    'pet_id' => $pet->id,
                    'description' => $service->name . " ({$pet->name})",
                    'unit' => 'un',
                    'pricing_mode' => 'unit',
                    'quantity' => 1,
                    'unit_price' => $pricing['unit_price'],
                    'subtotal' => $pricing['unit_price'],
                    'scheduled_date' => $schedDate,
                    'scheduled_time' => $schedTime,
                    'duration_minutes' => $pricing['duration_minutes'],
                    'professional_id' => $slotCheck['professional_id'],
                    'pricing_snapshot' => $pricing['snapshot'],
                ];
                $subtotal += $pricing['unit_price'];
                continue;
            }

            throw new RuntimeException('Tipo de item inválido no carrinho.');
        }

        $subtotal = round($subtotal, 2);
        $deliveryFee = $fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY
            ? round($this->config->getDeliveryFee(), 2)
            : 0.0;
        $total = round($subtotal + $deliveryFee, 2);

        $isDelivery = $fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY;
        $initialStatus = $isDelivery
            ? OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW
            : OnlineOrder::STATUS_AWAITING_PAYMENT;

        // 2. Persistência atômica do pedido (+ reservas + fatura + PIX se for retirada)
        $order = DB::transaction(function () use (
            $tutor,
            $branch,
            $defaultPetId,
            $origin,
            $initialStatus,
            $fulfillmentType,
            $deliveryAddress,
            $payload,
            $subtotal,
            $deliveryFee,
            $total,
            $preparedItems,
            $isDelivery
        ) {
            $order = OnlineOrder::create([
                'order_number' => OnlineOrder::generateOrderNumber(),
                'public_token' => OnlineOrder::generatePublicToken(),
                'tutor_id' => $tutor->id,
                'pet_id' => $defaultPetId,
                'branch_id' => $branch->id,
                'origin' => $origin,
                'status' => $initialStatus,
                'fulfillment_type' => $fulfillmentType,
                'delivery_approved' => $isDelivery ? null : true,
                'delivery_address' => $isDelivery ? $deliveryAddress : null,
                'delivery_notes' => $isDelivery ? ($payload['delivery_notes'] ?? null) : null,
                'notes' => $payload['notes'] ?? null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
            ]);

            foreach ($preparedItems as $itemData) {
                $order->items()->create($itemData);
            }

            OnlineOrderStatusHistory::create([
                'online_order_id' => $order->id,
                'from_status' => null,
                'to_status' => $initialStatus,
                'changed_by_user_id' => null,
                'notes' => $isDelivery
                    ? 'Pedido recebido via WhatsApp aguardando conferência manual de endereço de entrega.'
                    : 'Pedido recebido via WhatsApp com reserva temporária e cobrança PIX.',
                'created_at' => now(),
            ]);

            if (!$isDelivery) {
                $this->allocateAndGeneratePixCharge($order);
            }

            return $order->fresh(['items', 'invoice', 'tutor', 'pet', 'branch']);
        });

        // 3. Notificação WhatsApp (fora da transação para nunca reverter pedido por erro de rede)
        $this->notifier->notifyEvent($order, OnlineOrderNotificationService::EVENT_ORDER_RECEIVED);

        return $order;
    }

    /**
     * Opção A (Conferência Manual de Entrega):
     * A equipe aprova o endereço -> re-valida estoque/horários -> reserva 30 min -> cria fatura com taxa fixa -> gera PIX -> notifica tutor!
     */
    public function approveDelivery(OnlineOrder $order, User $actor, ?float $overrideDeliveryFee = null, ?string $notes = null): OnlineOrder
    {
        if ($order->status !== OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW) {
            throw new RuntimeException('Somente pedidos aguardando conferência de entrega podem ser aprovados.');
        }

        if (!$this->config->isDeliveryEnabledForBranch($order->branch_id)) {
            throw new RuntimeException('A entrega está desabilitada para esta unidade.');
        }

        $this->reservationService->expireStaleOrders($this->notifier);

        $updated = DB::transaction(function () use ($order, $actor, $overrideDeliveryFee, $notes) {
            $locked = OnlineOrder::lockForUpdate()->with(['items.product', 'items.service'])->findOrFail($order->id);
            if ($locked->status !== OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW) {
                throw new RuntimeException('Este pedido já foi processado.');
            }

            $fee = $overrideDeliveryFee !== null
                ? max(0.0, round($overrideDeliveryFee, 2))
                : round((float) $locked->delivery_fee, 2);

            $locked->update([
                'delivery_approved' => true,
                'delivery_approved_by' => $actor->id,
                'delivery_approved_at' => now(),
                'delivery_fee' => $fee,
                'total' => round((float) $locked->subtotal + $fee, 2),
                'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            ]);

            $this->allocateAndGeneratePixCharge($locked);

            OnlineOrderStatusHistory::create([
                'online_order_id' => $locked->id,
                'from_status' => OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW,
                'to_status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
                'changed_by_user_id' => $actor->id,
                'notes' => $notes ?: 'Endereço de entrega aprovado. Reserva criada e cobrança PIX gerada.',
                'created_at' => now(),
            ]);

            return $locked->fresh(['items', 'invoice', 'tutor', 'pet', 'branch']);
        });

        $this->notifier->notifyEvent($updated, OnlineOrderNotificationService::EVENT_DELIVERY_APPROVED_PIX);

        return $updated;
    }

    /**
     * Rejeita entrega fora da área atendida, cancela o pedido e notifica o tutor.
     */
    public function rejectDelivery(OnlineOrder $order, User $actor, string $reason): OnlineOrder
    {
        if ($order->status !== OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW) {
            throw new RuntimeException('Somente pedidos aguardando conferência de entrega podem ser rejeitados.');
        }

        $updated = DB::transaction(function () use ($order, $actor, $reason) {
            $locked = OnlineOrder::lockForUpdate()->findOrFail($order->id);
            $locked->update([
                'delivery_approved' => false,
                'delivery_approved_by' => $actor->id,
                'delivery_approved_at' => now(),
                'status' => OnlineOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            OnlineOrderStatusHistory::create([
                'online_order_id' => $locked->id,
                'from_status' => OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW,
                'to_status' => OnlineOrder::STATUS_CANCELLED,
                'changed_by_user_id' => $actor->id,
                'notes' => "Entrega não autorizada: {$reason}",
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });

        $this->notifier->notifyEvent($updated, OnlineOrderNotificationService::EVENT_CANCELLED_OR_EXPIRED);

        return $updated;
    }

    /**
     * Processa confirmação de pagamento vinda do webhook autenticado (chamado pelo PaymentService).
     * Garante idempotência, evita dupla contabilização e trata pagamentos atrasados sem estoque negativo ou dupla reserva.
     */
    public function handlePaymentWebhook(OnlineOrder $order, Invoice $invoice, array $webhookData, bool $deferNotification = false): array
    {
        $externalStatus = strtolower((string) ($webhookData['status'] ?? ''));
        $txid = (string) ($webhookData['transaction_id'] ?? $webhookData['txid'] ?? $webhookData['payment_id'] ?? $order->pix_txid ?? '');

        if ($externalStatus !== 'paid') {
            return ['success' => true, 'message' => 'Status não pago recebido; nenhuma baixa efetuada.', 'order_status' => $order->status];
        }

        $shouldNotifyPaid = false;

        $result = DB::transaction(function () use ($order, $invoice, $txid, &$shouldNotifyPaid) {
            $lockedOrder = OnlineOrder::lockForUpdate()->with(['items.product', 'items.service'])->findOrFail($order->id);
            $lockedInvoice = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);

            // Idempotência: se já está pago, retorna sem duplicar estoque, agenda ou notificação
            if ($lockedOrder->isPaid() || $lockedInvoice->status === 'paid') {
                return ['success' => true, 'idempotent' => true, 'order_status' => $lockedOrder->status];
            }

            // Caso 1: Pedido já expirou ou foi cancelado -> PAGAMENTO ATRASADO
            if (in_array($lockedOrder->status, [OnlineOrder::STATUS_EXPIRED, OnlineOrder::STATUS_CANCELLED, OnlineOrder::STATUS_PAID_LATE], true)) {
                $note = sprintf(
                    'Confirmação PIX recebida após expiração/cancelamento do pedido. TXID: %s | Valor: R$ %s.',
                    $txid ?: '-',
                    number_format((float) $lockedOrder->total, 2, ',', '.')
                );

                $fromStatus = $lockedOrder->status;
                $lockedOrder->update([
                    'status' => OnlineOrder::STATUS_PAID_LATE,
                    'late_payment_detected' => true,
                    'late_payment_notes' => $note,
                    'paid_at' => $lockedOrder->paid_at ?: now(),
                ]);

                OnlineOrderStatusHistory::create([
                    'online_order_id' => $lockedOrder->id,
                    'from_status' => $fromStatus,
                    'to_status' => OnlineOrder::STATUS_PAID_LATE,
                    'changed_by_user_id' => null,
                    'notes' => $note . ' Nenhuma baixa automática de estoque ou agendamento foi executada.',
                    'created_at' => now(),
                ]);

                Log::warning('OnlineOrderService: pagamento PIX atrasado detectado', [
                    'order_id' => $lockedOrder->id,
                    'txid' => $txid,
                ]);

                return ['success' => true, 'late_payment' => true, 'order_status' => OnlineOrder::STATUS_PAID_LATE];
            }

            // Caso 2: Pedido ainda aguardando pagamento -> re-verifica integridade física para nunca permitir estoque negativo
            $availability = $this->reservationService->verifyPhysicalAvailabilityForConfirmation($lockedOrder, true);
            if (!$availability['ok']) {
                $note = 'Pagamento PIX recebido, porém houve indisponibilidade física no momento da efetivação: ' . $availability['reason'];
                $fromStatus = $lockedOrder->status;
                $lockedOrder->update([
                    'status' => OnlineOrder::STATUS_PAID_LATE,
                    'late_payment_detected' => true,
                    'late_payment_notes' => $note,
                    'paid_at' => now(),
                ]);

                OnlineOrderStatusHistory::create([
                    'online_order_id' => $lockedOrder->id,
                    'from_status' => $fromStatus,
                    'to_status' => OnlineOrder::STATUS_PAID_LATE,
                    'changed_by_user_id' => null,
                    'notes' => $note,
                    'created_at' => now(),
                ]);

                return ['success' => true, 'late_payment' => true, 'order_status' => OnlineOrder::STATUS_PAID_LATE];
            }

            // Caso 3: Fluxo normal -> marca fatura como paga, efetiva reservas (cria Appointments) e dispara InvoicePaid (baixa estoque oficial)
            $paidAt = now();
            $lockedInvoice->update([
                'status' => 'paid',
                'paid_at' => $paidAt,
                'payment_method' => 'pix',
                'gateway_status' => 'paid',
                'gateway_transaction_id' => $txid ?: $lockedInvoice->gateway_transaction_id,
            ]);

            $fromStatus = $lockedOrder->status;
            $lockedOrder->update([
                'status' => OnlineOrder::STATUS_PAID,
                'paid_at' => $paidAt,
            ]);

            $this->reservationService->confirmForPaidOrder($lockedOrder);

            // Dispara InvoicePaid para baixar estoque oficialmente via DeductStockOnPaid (sem dupla baixa)
            InvoicePaid::dispatch($lockedInvoice->fresh());

            OnlineOrderStatusHistory::create([
                'online_order_id' => $lockedOrder->id,
                'from_status' => $fromStatus,
                'to_status' => OnlineOrder::STATUS_PAID,
                'changed_by_user_id' => null,
                'notes' => "Pagamento PIX confirmado automaticamente (TXID: {$txid}). Estoque e agendamentos efetivados.",
                'created_at' => $paidAt,
            ]);

            $shouldNotifyPaid = true;

            return ['success' => true, 'order_status' => OnlineOrder::STATUS_PAID];
        });

        if ($shouldNotifyPaid) {
            if ($deferNotification) {
                $result['_notify_paid_order_id'] = $order->id;
            } else {
                $this->notifyPaidOrder($order->id);
            }
        }

        return $result;
    }

    public function notifyPaidOrder(int $orderId): void
    {
        $freshOrder = OnlineOrder::find($orderId);
        if ($freshOrder) {
            $this->notifier->notifyEvent($freshOrder, OnlineOrderNotificationService::EVENT_PIX_CONFIRMED);
        }
    }

    /**
     * Transição administrativa de status operacional com validação estrita e notificação WhatsApp.
     */
    public function transitionStatus(OnlineOrder $order, string $newStatus, ?User $actor = null, ?string $notes = null): OnlineOrder
    {
        if (!$order->canTransitionTo($newStatus)) {
            throw new RuntimeException("Transição de status inválida: de \"{$order->statusLabel()}\" para \"{$newStatus}\".");
        }

        $updated = DB::transaction(function () use ($order, $newStatus, $actor, $notes) {
            $locked = OnlineOrder::lockForUpdate()->findOrFail($order->id);
            if (!$locked->canTransitionTo($newStatus)) {
                throw new RuntimeException('Transição de status não permitida para o estado atual.');
            }

            $fromStatus = $locked->status;
            $updates = ['status' => $newStatus];

            if ($newStatus === OnlineOrder::STATUS_COMPLETED) {
                $updates['completed_at'] = now();
            }

            if ($newStatus === OnlineOrder::STATUS_CANCELLED) {
                $updates['cancelled_at'] = now();
                $updates['cancellation_reason'] = $notes ?: 'Cancelado pela equipe administrativa.';

                $this->reservationService->releaseForOrder($locked);

                if ($locked->invoice_id) {
                    Invoice::withoutGlobalScopes()
                        ->where('id', $locked->invoice_id)
                        ->where('status', 'pending')
                        ->update(['status' => 'cancelled']);
                }
            }

            $locked->update($updates);

            OnlineOrderStatusHistory::create([
                'online_order_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => $newStatus,
                'changed_by_user_id' => $actor?->id,
                'notes' => $notes,
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });

        $eventMap = [
            OnlineOrder::STATUS_IN_SERVICE => OnlineOrderNotificationService::EVENT_PREPARING,
            OnlineOrder::STATUS_PREPARING => OnlineOrderNotificationService::EVENT_PREPARING,
            OnlineOrder::STATUS_READY_FOR_PICKUP => OnlineOrderNotificationService::EVENT_READY_FOR_PICKUP,
            OnlineOrder::STATUS_OUT_FOR_DELIVERY => OnlineOrderNotificationService::EVENT_OUT_FOR_DELIVERY,
            OnlineOrder::STATUS_COMPLETED => OnlineOrderNotificationService::EVENT_COMPLETED,
            OnlineOrder::STATUS_CANCELLED => OnlineOrderNotificationService::EVENT_CANCELLED_OR_EXPIRED,
        ];

        if (isset($eventMap[$newStatus])) {
            $this->notifier->notifyEvent($updated, $eventMap[$newStatus]);
        }

        return $updated;
    }

    /**
     * Regularização administrativa de pagamento atrasado (quando ainda há estoque e horário disponíveis).
     */
    public function regularizeLatePayment(OnlineOrder $order, User $actor, ?string $notes = null): OnlineOrder
    {
        if ($order->status !== OnlineOrder::STATUS_PAID_LATE) {
            throw new RuntimeException('Este pedido não está marcado como pagamento atrasado.');
        }

        $updated = DB::transaction(function () use ($order, $actor, $notes) {
            $locked = OnlineOrder::lockForUpdate()->with(['items.product', 'items.service'])->findOrFail($order->id);
            $availability = $this->reservationService->verifyPhysicalAvailabilityForConfirmation($locked, false);
            if (!$availability['ok']) {
                throw new RuntimeException('Não é possível regularizar automaticamente: ' . $availability['reason']);
            }

            $invoice = Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->invoice_id);
            $paidAt = $locked->paid_at ?: now();

            $invoice->update([
                'status' => 'paid',
                'paid_at' => $paidAt,
                'payment_method' => 'pix',
            ]);

            $locked->update([
                'status' => OnlineOrder::STATUS_PAID,
                'late_payment_notes' => trim(($locked->late_payment_notes ? $locked->late_payment_notes . "\n" : '') . 'Regularizado manualmente por ' . $actor->name . '.'),
            ]);

            $this->reservationService->confirmForPaidOrder($locked);
            InvoicePaid::dispatch($invoice->fresh());

            OnlineOrderStatusHistory::create([
                'online_order_id' => $locked->id,
                'from_status' => OnlineOrder::STATUS_PAID_LATE,
                'to_status' => OnlineOrder::STATUS_PAID,
                'changed_by_user_id' => $actor->id,
                'notes' => $notes ?: 'Pagamento atrasado regularizado manualmente com efetivação de estoque e agenda.',
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });

        $this->notifier->notifyEvent($updated, OnlineOrderNotificationService::EVENT_PIX_CONFIRMED);

        return $updated;
    }

    /**
     * Solicita estorno via PSP dinâmico para um pagamento atrasado e cancela o pedido.
     */
    public function refundLatePayment(OnlineOrder $order, User $actor, ?string $reason = null): OnlineOrder
    {
        if ($order->status !== OnlineOrder::STATUS_PAID_LATE) {
            throw new RuntimeException('Somente pedidos com pagamento atrasado podem usar o estorno administrativo por este fluxo.');
        }

        $invoice = Invoice::withoutGlobalScopes()->find($order->invoice_id);
        $refundResult = ['success' => false, 'message' => 'Fatura não encontrada.'];
        if ($invoice) {
            $refundResult = $this->paymentService->refundDynamicPixCharge($invoice, (float) $order->total, $reason);
        }

        $refundMessage = $refundResult['success']
            ? 'Estorno PIX solicitado com sucesso no PSP.'
            : ('Cancelamento registrado; atenção ao estorno no PSP: ' . ($refundResult['message'] ?? 'verifique o painel do PSP'));

        $updated = DB::transaction(function () use ($order, $actor, $reason, $refundMessage) {
            $locked = OnlineOrder::lockForUpdate()->findOrFail($order->id);
            $locked->update([
                'status' => OnlineOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason ?: 'Pagamento recebido após expiração — estorno solicitado.',
                'late_payment_notes' => trim(($locked->late_payment_notes ? $locked->late_payment_notes . "\n" : '') . $refundMessage),
            ]);

            if ($locked->invoice_id) {
                Invoice::withoutGlobalScopes()
                    ->where('id', $locked->invoice_id)
                    ->update(['status' => 'cancelled']);
            }

            OnlineOrderStatusHistory::create([
                'online_order_id' => $locked->id,
                'from_status' => OnlineOrder::STATUS_PAID_LATE,
                'to_status' => OnlineOrder::STATUS_CANCELLED,
                'changed_by_user_id' => $actor->id,
                'notes' => $refundMessage,
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });

        $this->notifier->notifyEvent($updated, OnlineOrderNotificationService::EVENT_CANCELLED_OR_EXPIRED);

        return $updated;
    }

    /**
     * Reserva estoque/horários por 30 min, cria Invoice única (origin='whatsapp', branch_id explícito) e gera PIX dinâmico.
     */
    private function allocateAndGeneratePixCharge(OnlineOrder $order): void
    {
        $ttl = $this->config->getReservationTtlMinutes();
        $expiresAt = $this->reservationService->reserveForOrder($order, $ttl);

        $order->loadMissing('items');

        $systemUserId = $order->delivery_approved_by
            ?: auth('web')->id()
            ?: User::where('is_active', true)->orderBy('id')->value('id')
            ?: User::orderBy('id')->value('id');

        $invoice = Invoice::create([
            'branch_id' => $order->branch_id,
            'tutor_id' => $order->tutor_id,
            'user_id' => $systemUserId,
            'invoice_number' => Invoice::generateNumber(),
            'origin' => $order->origin ?: 'whatsapp',
            'subtotal' => $order->subtotal,
            'discount' => 0,
            'tax' => 0,
            'total' => $order->total,
            'status' => 'pending',
            'payment_method' => 'pix',
            'due_date' => now()->toDateString(),
            'notes' => "Pedido Online #{$order->order_number} ({$order->fulfillmentLabel()})",
        ]);

        foreach ($order->items as $item) {
            InvoiceItem::create([
                'branch_id' => $order->branch_id,
                'invoice_id' => $invoice->id,
                'item_type' => $item->item_type,
                'item_id' => $item->item_type === 'product' ? $item->product_id : $item->service_id,
                'product_id' => $item->product_id,
                'service_id' => $item->service_id,
                'description' => $item->description,
                'unit' => $item->unit ?: 'un',
                'pricing_mode' => $item->pricing_mode ?: 'unit',
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => 0,
                'total' => $item->subtotal,
            ]);
        }

        if ((float) $order->delivery_fee > 0) {
            InvoiceItem::create([
                'branch_id' => $order->branch_id,
                'invoice_id' => $invoice->id,
                'item_type' => 'other',
                'item_id' => null,
                'product_id' => null,
                'service_id' => null,
                'description' => 'Taxa de entrega',
                'unit' => 'un',
                'pricing_mode' => 'unit',
                'quantity' => 1,
                'unit_price' => $order->delivery_fee,
                'discount' => 0,
                'total' => $order->delivery_fee,
            ]);
        }

        $tutor = $order->tutor;
        $payer = array_filter([
            'name' => $tutor?->name,
            'cpf' => $tutor?->cpf,
            'email' => $tutor?->email,
            'phone' => $tutor?->phone,
        ], fn ($v) => $v !== null && $v !== '');

        $pixCharge = $this->paymentService->createDynamicPixCharge($invoice, $ttl, $payer);
        if (empty($pixCharge['success'])) {
            throw new RuntimeException(
                $pixCharge['message'] ?? 'Não foi possível gerar a cobrança PIX dinâmica. Verifique a configuração do gateway PIX PSP.'
            );
        }

        $pixExpiresAt = !empty($pixCharge['expires_at'])
            ? \Carbon\Carbon::parse($pixCharge['expires_at'])
            : $expiresAt;

        $order->update([
            'invoice_id' => $invoice->id,
            'pix_qr_code' => $pixCharge['qr_code'] ?? null,
            'pix_qr_code_base64' => $pixCharge['qr_code_base64'] ?? null,
            'pix_txid' => $pixCharge['txid'] ?? $pixCharge['transaction_id'] ?? null,
            'pix_expires_at' => $pixExpiresAt,
            'reserved_until' => $expiresAt,
        ]);
    }

    private function assertTutorOwnsPet(Tutor $tutor, int $petId): Pet
    {
        $pet = $tutor->pets()->where('pets.id', $petId)->first();
        if (!$pet) {
            throw new RuntimeException('O pet selecionado não pertence ao tutor identificado.');
        }

        return $pet;
    }
}
