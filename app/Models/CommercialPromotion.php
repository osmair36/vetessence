<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialPromotion extends Model
{
    public const RULE_FIXED_PRICE = 'fixed_price';
    public const RULE_PERCENT_DISCOUNT = 'percent_discount';
    public const RULE_FIXED_DISCOUNT = 'fixed_discount';
    public const RULE_QUANTITY_TIER = 'quantity_tier';

    protected $fillable = [
        'branch_id',
        'customer_group_id',
        'category_id',
        'product_id',
        'service_id',
        'name',
        'code',
        'rule_type',
        'value',
        'min_quantity',
        'channel',
        'stackable',
        'priority',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_quantity' => 'decimal:3',
        'stackable' => 'boolean',
        'priority' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCurrentlyActive(?Carbon $at = null): bool
    {
        if (!$this->is_active) {
            return false;
        }
        $now = $at ?? now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }

        return true;
    }

    public function ruleTypeLabel(): string
    {
        return match ($this->rule_type) {
            self::RULE_FIXED_PRICE => 'Preço Fixo Promocional',
            self::RULE_PERCENT_DISCOUNT => 'Desconto Percentual (%)',
            self::RULE_FIXED_DISCOUNT => 'Desconto em Valor (R$)',
            self::RULE_QUANTITY_TIER => 'Desconto por Quantidade (%)',
            default => ucfirst((string) $this->rule_type),
        };
    }
}
