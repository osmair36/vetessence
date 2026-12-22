<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LabelPrintLog extends Model
{
    protected $fillable = [
        'branch_id',
        'user_id',
        'target_type',
        'product_id',
        'inventory_batch_id',
        'inventory_container_id',
        'code_value',
        'format',
        'copies',
        'include_price',
        'include_expiry',
        'is_reprint',
        'printed_at',
    ];

    protected $casts = [
        'copies' => 'integer',
        'include_price' => 'boolean',
        'include_expiry' => 'boolean',
        'is_reprint' => 'boolean',
        'printed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Logs de impressão de etiquetas são imutáveis.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Logs de impressão de etiquetas não podem ser excluídos.');
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(InventoryContainer::class, 'inventory_container_id');
    }
}
