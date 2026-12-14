<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineStockReservation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CONSUMED = 'consumed';
    public const STATUS_RELEASED = 'released';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'online_order_id',
        'online_order_item_id',
        'product_id',
        'branch_id',
        'quantity',
        'status',
        'expires_at',
        'released_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
