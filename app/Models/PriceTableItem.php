<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceTableItem extends Model
{
    protected $fillable = [
        'price_table_id',
        'item_type',
        'product_id',
        'service_id',
        'pricing_mode',
        'species',
        'size',
        'min_quantity',
        'price',
        'is_active',
    ];

    protected $casts = [
        'min_quantity' => 'decimal:3',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
