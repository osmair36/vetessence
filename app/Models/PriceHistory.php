<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceHistory extends Model
{
    protected $fillable = [
        'branch_id',
        'batch_uuid',
        'item_type',
        'item_id',
        'item_name',
        'field_changed',
        'old_price',
        'new_price',
        'delta_percent',
        'reason',
        'changed_by',
        'changed_at',
    ];

    protected $casts = [
        'old_price' => 'decimal:2',
        'new_price' => 'decimal:2',
        'delta_percent' => 'decimal:2',
        'changed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Registros de histórico de preços são imutáveis.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Registros de histórico de preços não podem ser excluídos.');
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
