<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineSlotReservation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_RELEASED = 'released';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'online_order_id',
        'online_order_item_id',
        'branch_id',
        'service_id',
        'professional_id',
        'resource_type',
        'date',
        'start_time',
        'end_time',
        'status',
        'slot_lock_key',
        'expires_at',
        'released_at',
    ];

    public static function buildSlotLockKey(?int $professionalId, ?string $date, ?string $startTime): ?string
    {
        if (!$professionalId || !$date || !$startTime) {
            return null;
        }

        $dateStr = substr(trim($date), 0, 10);
        $hhmm = substr(trim($startTime), 0, 5);
        if ($dateStr === '' || $hhmm === '') {
            return null;
        }

        return "res:{$professionalId}:{$dateStr}:{$hhmm}";
    }

    protected $casts = [
        'date' => 'date',
        'expires_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function scopeActiveUnexpired($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where('expires_at', '>', now());
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OnlineOrderItem::class, 'online_order_item_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id');
    }
}
