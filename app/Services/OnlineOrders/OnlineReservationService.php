<?php

namespace App\Services\OnlineOrders;

use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlineOrderStatusHistory;
use App\Models\OnlineSlotReservation;
use App\Models\OnlineStockReservation;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\SchemaCache as Schema;
use RuntimeException;

class OnlineReservationService
{
    public function __construct(
        private readonly OnlineScheduleService $scheduleService,
    ) {}

    /**
     * Cria reservas temporárias de estoque e horários (padrão 30 min) para todos os itens do pedido.
     * Deve ser chamado dentro ou fora de transação (cria sua própria transação aninhada segura).
     */
    public function reserveForOrder(OnlineOrder $order, int $ttlMinutes = 30): Carbon
    {
        $expiresAt = now()->addMinutes(max(5, $ttlMinutes));

        DB::transaction(function () use ($order, $expiresAt) {
            $order->loadMissing(['items.product', 'items.service']);

            foreach ($order->items as $item) {
                if ($item->item_type === 'product' && $item->product_id) {
                    $product = Product::lockForUpdate()->find($item->product_id);
                    if (!$product || !$product->is_active || !$product->available_online) {
                        throw new RuntimeException("O produto \"{$item->description}\" não está mais disponível para venda online.");
                    }

                    $activeReserved = (float) OnlineStockReservation::where('product_id', $product->id)
                        ->activeUnexpired()
                        ->sum('quantity');

                    $available = max(0.0, round((float) $product->stock - $activeReserved, 3));
                    if ((float) $item->quantity > $available) {
                        throw new RuntimeException(
                            "Estoque insuficiente para \"{$product->name}\". Disponível no momento: {$available}."
                        );
                    }

                    OnlineStockReservation::create([
                        'online_order_id' => $order->id,
                        'online_order_item_id' => $item->id,
                        'product_id' => $product->id,
                        'branch_id' => $order->branch_id,
                        'quantity' => $item->quantity,
                        'status' => OnlineStockReservation::STATUS_ACTIVE,
                        'expires_at' => $expiresAt,
                    ]);
                }

                if ($item->item_type === 'service' && $item->service_id) {
                    $service = $item->service;
                    if (!$service || !$service->is_active || !$service->available_online) {
                        throw new RuntimeException("O serviço \"{$item->description}\" não está mais disponível para agendamento online.");
                    }
                    if (!$item->scheduled_date || !$item->scheduled_time) {
                        throw new RuntimeException("Data e horário são obrigatórios para o serviço \"{$service->name}\".");
                    }

                    $dateStr = $item->scheduled_date->format('Y-m-d');
                    $startHHMM = substr($item->scheduled_time, 0, 5);
                    $lockScope = $item->professional_id
                        ? "slot-booking:vet:{$item->professional_id}:{$dateStr}"
                        : "slot-booking:branch:{$order->branch_id}:{$dateStr}";

                    Cache::lock($lockScope, 15)->block(8, function () use ($service, $order, $item, $dateStr, $startHHMM, $expiresAt) {
                        if ($item->professional_id) {
                            $driver = DB::connection()->getDriverName();
                            if ($driver === 'sqlite') {
                                DB::statement('PRAGMA busy_timeout = 5000');
                                DB::table('users')->where('id', $item->professional_id)->update(['updated_at' => DB::raw('updated_at')]);
                            } else {
                                \App\Models\User::whereKey($item->professional_id)->lockForUpdate()->first();
                            }
                        }

                        $check = $this->scheduleService->checkSlotAvailability(
                            $service,
                            $order->branch_id,
                            $dateStr,
                            $item->scheduled_time,
                            $item->professional_id
                        );

                        if (!$check['available']) {
                            throw new RuntimeException($check['reason'] ?? "Horário indisponível para \"{$service->name}\".");
                        }

                        if ($check['professional_id'] && !$item->professional_id) {
                            $item->update(['professional_id' => $check['professional_id']]);
                        }

                        $slotData = [
                            'online_order_id' => $order->id,
                            'online_order_item_id' => $item->id,
                            'branch_id' => $order->branch_id,
                            'service_id' => $service->id,
                            'professional_id' => $check['professional_id'],
                            'resource_type' => $check['resource_type'],
                            'date' => $dateStr,
                            'start_time' => $startHHMM,
                            'end_time' => $check['end_time'],
                            'status' => OnlineSlotReservation::STATUS_ACTIVE,
                            'expires_at' => $expiresAt,
                        ];

                        if (Schema::hasColumn('online_slot_reservations', 'slot_lock_key') && $check['professional_id']) {
                            $slotData['slot_lock_key'] = OnlineSlotReservation::buildSlotLockKey(
                                (int) $check['professional_id'],
                                $dateStr,
                                $startHHMM
                            );
                        }

                        try {
                            OnlineSlotReservation::create($slotData);
                        } catch (QueryException $e) {
                            $msg = strtolower($e->getMessage());
                            if (str_contains($msg, 'slot_lock_key') || str_contains($msg, 'unique constraint') || str_contains($msg, 'duplicate entry')) {
                                throw new RuntimeException("Este horário acabou de ser reservado para \"{$service->name}\". Escolha outro horário.");
                            }
                            throw $e;
                        }
                    });
                }
            }

            $order->update(['reserved_until' => $expiresAt]);
        });

        return $expiresAt;
    }

    /**
     * Libera todas as reservas ativas de um pedido (cancelamento / rejeição / expiração).
     */
    public function releaseForOrder(OnlineOrder $order, string $stockStatus = OnlineStockReservation::STATUS_RELEASED, string $slotStatus = OnlineSlotReservation::STATUS_RELEASED): void
    {
        $now = now();

        OnlineStockReservation::where('online_order_id', $order->id)
            ->where('status', OnlineStockReservation::STATUS_ACTIVE)
            ->update([
                'status' => $stockStatus,
                'released_at' => $now,
            ]);

        $slotReleaseData = [
            'status' => $slotStatus,
            'released_at' => $now,
        ];
        if (Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
            $slotReleaseData['slot_lock_key'] = null;
        }

        OnlineSlotReservation::where('online_order_id', $order->id)
            ->where('status', OnlineSlotReservation::STATUS_ACTIVE)
            ->update($slotReleaseData);
    }

    /**
     * Efetiva reservas após confirmação do PIX:
     * - Marca reservas de estoque como 'consumed' (a baixa física ocorre no listener DeductStockOnPaid via InvoicePaid).
     * - Marca reservas de horário como 'confirmed' e cria agendamentos definitivos (Appointment + AppointmentService).
     */
    public function confirmForPaidOrder(OnlineOrder $order): void
    {
        $order->loadMissing(['items.service', 'items.pet', 'invoice', 'slotReservations']);

        OnlineStockReservation::where('online_order_id', $order->id)
            ->where('status', OnlineStockReservation::STATUS_ACTIVE)
            ->update(['status' => OnlineStockReservation::STATUS_CONSUMED]);

        foreach ($order->items as $item) {
            if ($item->item_type !== 'service' || !$item->service_id || $item->appointment_id) {
                continue;
            }

            $slotRes = $order->slotReservations
                ->firstWhere('online_order_item_id', $item->id);

            $resourceType = $slotRes?->resource_type
                ?? $this->scheduleService->classifyResourceType($item->service);

            $appointmentType = $resourceType === 'grooming' ? 'grooming' : 'consulta';
            $petId = $item->pet_id ?: $order->pet_id;

            if (!$petId) {
                continue;
            }

            $vetId = $resourceType === 'vet' ? ($item->professional_id ?: $slotRes?->professional_id) : null;
            $groomerId = $resourceType === 'grooming' ? ($item->professional_id ?: $slotRes?->professional_id) : null;
            $dateStr = $item->scheduled_date?->format('Y-m-d');
            $timeStr = substr((string) $item->scheduled_time, 0, 5);

            $aptData = [
                'branch_id' => $order->branch_id,
                'pet_id' => $petId,
                'vet_id' => $vetId,
                'groomer_id' => $groomerId,
                'date' => $dateStr,
                'time' => $timeStr,
                'duration' => max(15, (int) ($item->duration_minutes ?: $item->service?->duration ?: 30)),
                'type' => $appointmentType,
                'status' => 'confirmed',
                'reason' => "Pedido Online #{$order->order_number} — {$item->description}",
                'notes' => 'Agendamento confirmado automaticamente após pagamento PIX via WhatsApp.',
            ];
            if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                $aptData['slot_lock_key'] = Appointment::buildProfessionalSlotLockKey($vetId ? (int) $vetId : null, $groomerId ? (int) $groomerId : null, $dateStr, $timeStr);
            }

            $appointment = Appointment::create($aptData);

            AppointmentService::create([
                'appointment_id' => $appointment->id,
                'service_id' => $item->service_id,
                'quantity' => max(1, (int) round((float) $item->quantity)),
                'price' => $item->unit_price,
                'discount' => 0,
            ]);

            if ($order->invoice_id) {
                $appointment->invoices()->syncWithoutDetaching([$order->invoice_id]);
            }

            $item->update(['appointment_id' => $appointment->id]);

            $confirmSlotData = ['status' => OnlineSlotReservation::STATUS_CONFIRMED];
            if (Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
                $confirmSlotData['slot_lock_key'] = null;
            }

            if ($slotRes) {
                $slotRes->update($confirmSlotData);
            }
        }

        $remainingConfirmData = ['status' => OnlineSlotReservation::STATUS_CONFIRMED];
        if (Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
            $remainingConfirmData['slot_lock_key'] = null;
        }

        OnlineSlotReservation::where('online_order_id', $order->id)
            ->where('status', OnlineSlotReservation::STATUS_ACTIVE)
            ->update($remainingConfirmData);
    }

    /**
     * Verifica se todos os itens de um pedido ainda possuem estoque físico e horário livres
     * (usado para validar pagamento no webhook ou regularização de pagamento atrasado).
     *
     * @return array{ok:bool, reason:?string}
     */
    public function verifyPhysicalAvailabilityForConfirmation(OnlineOrder $order, bool $ignoreOwnReservations = true): array
    {
        $order->loadMissing(['items.product', 'items.service']);

        foreach ($order->items as $item) {
            if ($item->item_type === 'product' && $item->product_id) {
                $product = Product::find($item->product_id);
                if (!$product) {
                    return ['ok' => false, 'reason' => "Produto \"{$item->description}\" não encontrado."];
                }

                $otherReserved = (float) OnlineStockReservation::where('product_id', $product->id)
                    ->when($ignoreOwnReservations, fn ($q) => $q->where('online_order_id', '!=', $order->id))
                    ->activeUnexpired()
                    ->sum('quantity');

                $available = max(0.0, round((float) $product->stock - $otherReserved, 3));
                if ((float) $item->quantity > $available || (float) $product->stock < (float) $item->quantity) {
                    return [
                        'ok' => false,
                        'reason' => "Estoque físico insuficiente para \"{$product->name}\" (estoque atual: {$product->stock}).",
                    ];
                }
            }

            if ($item->item_type === 'service' && $item->service_id && !$item->appointment_id) {
                if (!$ignoreOwnReservations && $item->service && $item->scheduled_date && $item->scheduled_time) {
                    $check = $this->scheduleService->checkSlotAvailability(
                        $item->service,
                        $order->branch_id,
                        $item->scheduled_date->format('Y-m-d'),
                        $item->scheduled_time,
                        $item->professional_id
                    );
                    if (!$check['available']) {
                        return ['ok' => false, 'reason' => $check['reason'] ?? 'Horário não está mais disponível.'];
                    }
                }
            }
        }

        return ['ok' => true, 'reason' => null];
    }

    /**
     * Expira pedidos aguardando pagamento cujo prazo de reserva (30 min) venceu,
     * liberando estoque e horários e cancelando a fatura pendente.
     *
     * @return int Quantidade de pedidos expirados
     */
    public function expireStaleOrders(?OnlineOrderNotificationService $notifier = null, bool $throttled = false): int
    {
        if ($throttled && !app()->runningUnitTests() && !Cache::add('online_orders:expire_stale_throttle', 1, 15)) {
            return 0;
        }

        $now = now();

        // Limpa reservas órfãs expiradas primeiro
        OnlineStockReservation::where('status', OnlineStockReservation::STATUS_ACTIVE)
            ->where('expires_at', '<=', $now)
            ->update([
                'status' => OnlineStockReservation::STATUS_EXPIRED,
                'released_at' => $now,
            ]);

        $expiredSlotData = [
            'status' => OnlineSlotReservation::STATUS_EXPIRED,
            'released_at' => $now,
        ];
        if (Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
            $expiredSlotData['slot_lock_key'] = null;
        }

        OnlineSlotReservation::where('status', OnlineSlotReservation::STATUS_ACTIVE)
            ->where('expires_at', '<=', $now)
            ->update($expiredSlotData);

        $staleOrders = OnlineOrder::where('status', OnlineOrder::STATUS_AWAITING_PAYMENT)
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<=', $now)
            ->get();

        $expiredCount = 0;

        foreach ($staleOrders as $order) {
            $didExpire = DB::transaction(function () use ($order, $now) {
                $locked = OnlineOrder::lockForUpdate()->find($order->id);
                if (!$locked || $locked->status !== OnlineOrder::STATUS_AWAITING_PAYMENT) {
                    return false;
                }

                $this->releaseForOrder(
                    $locked,
                    OnlineStockReservation::STATUS_EXPIRED,
                    OnlineSlotReservation::STATUS_EXPIRED
                );

                if ($locked->invoice_id) {
                    Invoice::withoutGlobalScopes()
                        ->where('id', $locked->invoice_id)
                        ->where('status', 'pending')
                        ->update(['status' => 'cancelled']);
                }

                $fromStatus = $locked->status;
                $locked->update([
                    'status' => OnlineOrder::STATUS_EXPIRED,
                    'cancelled_at' => $now,
                    'cancellation_reason' => 'Prazo de pagamento PIX expirado (reserva liberada automaticamente).',
                ]);

                OnlineOrderStatusHistory::create([
                    'online_order_id' => $locked->id,
                    'from_status' => $fromStatus,
                    'to_status' => OnlineOrder::STATUS_EXPIRED,
                    'changed_by_user_id' => null,
                    'notes' => 'Expiração automática após término do prazo de reserva.',
                    'created_at' => $now,
                ]);

                return true;
            });

            if ($didExpire) {
                $expiredCount++;
                if ($notifier) {
                    $notifier->notifyEvent($order->fresh(), 'cancelled_or_expired');
                }
            }
        }

        return $expiredCount;
    }
}
