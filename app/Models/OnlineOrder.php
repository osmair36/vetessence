<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnlineOrder extends Model
{
    public const STATUS_AWAITING_DELIVERY_REVIEW = 'awaiting_delivery_review';
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';
    public const STATUS_PAID = 'paid';
    public const STATUS_PAID_LATE = 'paid_late';
    public const STATUS_IN_SERVICE = 'in_service';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public const FULFILLMENT_PICKUP = 'pickup';
    public const FULFILLMENT_DELIVERY = 'delivery';

    protected $fillable = [
        'order_number',
        'public_token',
        'tutor_id',
        'pet_id',
        'branch_id',
        'invoice_id',
        'origin',
        'status',
        'fulfillment_type',
        'delivery_approved',
        'delivery_approved_by',
        'delivery_approved_at',
        'delivery_address',
        'delivery_notes',
        'notes',
        'subtotal',
        'delivery_fee',
        'total',
        'pix_qr_code',
        'pix_qr_code_base64',
        'pix_txid',
        'pix_expires_at',
        'reserved_until',
        'paid_at',
        'late_payment_detected',
        'late_payment_notes',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'delivery_approved' => 'boolean',
        'delivery_approved_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total' => 'decimal:2',
        'pix_expires_at' => 'datetime',
        'reserved_until' => 'datetime',
        'paid_at' => 'datetime',
        'late_payment_detected' => 'boolean',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public static function statusLabels(): array
    {
        return [
            self::STATUS_AWAITING_DELIVERY_REVIEW => 'Aguardando conferência de entrega',
            self::STATUS_AWAITING_PAYMENT => 'Aguardando pagamento PIX',
            self::STATUS_PAID => 'Pago',
            self::STATUS_PAID_LATE => 'Pagamento atrasado (regularizar)',
            self::STATUS_IN_SERVICE => 'Em atendimento',
            self::STATUS_PREPARING => 'Em preparação',
            self::STATUS_READY_FOR_PICKUP => 'Pronto para retirada',
            self::STATUS_OUT_FOR_DELIVERY => 'Saiu para entrega',
            self::STATUS_COMPLETED => 'Concluído',
            self::STATUS_CANCELLED => 'Cancelado',
            self::STATUS_EXPIRED => 'Expirado',
        ];
    }

    public static function statusBadges(): array
    {
        return [
            self::STATUS_AWAITING_DELIVERY_REVIEW => 'warning',
            self::STATUS_AWAITING_PAYMENT => 'info',
            self::STATUS_PAID => 'success',
            self::STATUS_PAID_LATE => 'danger',
            self::STATUS_IN_SERVICE => 'primary',
            self::STATUS_PREPARING => 'primary',
            self::STATUS_READY_FOR_PICKUP => 'success',
            self::STATUS_OUT_FOR_DELIVERY => 'info',
            self::STATUS_COMPLETED => 'dark',
            self::STATUS_CANCELLED => 'secondary',
            self::STATUS_EXPIRED => 'secondary',
        ];
    }

    public static function generateOrderNumber(): string
    {
        $prefix = 'WA-' . now()->format('Ymd') . '-';
        $attempt = 0;

        do {
            $candidate = $prefix . strtoupper(bin2hex(random_bytes(3)));
            $attempt++;
        } while (static::where('order_number', $candidate)->exists() && $attempt < 10);

        return $candidate;
    }

    public static function generatePublicToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    public function statusBadge(): string
    {
        return self::statusBadges()[$this->status] ?? 'secondary';
    }

    public function fulfillmentLabel(): string
    {
        return $this->fulfillment_type === self::FULFILLMENT_DELIVERY ? 'Entrega' : 'Retirada na clínica';
    }

    /**
     * Transições operacionais permitidas a partir do status atual.
     *
     * @return array<int, string>
     */
    public function allowedNextStatuses(): array
    {
        $isDelivery = $this->fulfillment_type === self::FULFILLMENT_DELIVERY;

        return match ($this->status) {
            self::STATUS_AWAITING_DELIVERY_REVIEW => [
                self::STATUS_CANCELLED,
            ],
            self::STATUS_AWAITING_PAYMENT => [
                self::STATUS_CANCELLED,
            ],
            self::STATUS_PAID => [
                self::STATUS_IN_SERVICE,
                self::STATUS_PREPARING,
                $isDelivery ? self::STATUS_OUT_FOR_DELIVERY : self::STATUS_READY_FOR_PICKUP,
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_IN_SERVICE => [
                self::STATUS_PREPARING,
                $isDelivery ? self::STATUS_OUT_FOR_DELIVERY : self::STATUS_READY_FOR_PICKUP,
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_PREPARING => [
                $isDelivery ? self::STATUS_OUT_FOR_DELIVERY : self::STATUS_READY_FOR_PICKUP,
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_READY_FOR_PICKUP => [
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_OUT_FOR_DELIVERY => [
                self::STATUS_COMPLETED,
                self::STATUS_CANCELLED,
            ],
            default => [],
        };
    }

    public function canTransitionTo(string $targetStatus): bool
    {
        return in_array($targetStatus, $this->allowedNextStatuses(), true);
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [
            self::STATUS_PAID,
            self::STATUS_IN_SERVICE,
            self::STATUS_PREPARING,
            self::STATUS_READY_FOR_PICKUP,
            self::STATUS_OUT_FOR_DELIVERY,
            self::STATUS_COMPLETED,
        ], true);
    }

    public function hasProducts(): bool
    {
        return $this->items->contains(fn (OnlineOrderItem $i) => $i->item_type === 'product');
    }

    public function hasServices(): bool
    {
        return $this->items->contains(fn (OnlineOrderItem $i) => $i->item_type === 'service');
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutGlobalScopes();
    }

    public function deliveryApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(OnlineStockReservation::class);
    }

    public function slotReservations(): HasMany
    {
        return $this->hasMany(OnlineSlotReservation::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OnlineOrderStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class)->withoutGlobalScopes()->orderByDesc('created_at');
    }
}
