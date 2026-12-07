<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    public const PRODUCT_TYPES = [
        'vaccine' => 'Vacina',
        'dewormer' => 'Vermífugo',
        'antiparasitic' => 'Antiparasitário',
        'medication' => 'Medicamento',
        'food' => 'Ração / Nutrição',
        'accessory' => 'Acessório',
        'other' => 'Outro',
    ];

    protected $fillable = [
        'category_id', 'supplier_id', 'product_type', 'sku', 'barcode', 'batch_number',
        'lot_number', 'name', 'manufacturer', 'description', 'unit', 'cost_price',
        'sale_price', 'fractional_cost_price', 'fractional_sale_price', 'stock', 'min_stock', 'max_stock',
        'stock_unit', 'dispensing_unit', 'package_quantity', 'allows_fractional',
        'requires_container_tracking', 'opened_use_days', 'reconstituted_use_days',
        'active_ingredient', 'presentation', 'usage_instructions',
        'target_species', 'reapplication_interval', 'reapplication_unit',
        'expiration_date', 'is_active',
        'ncm', 'cest', 'cfop', 'cst', 'csosn', 'ibpt_percentage',
        'weight_kg', 'icms_origin', 'icms_cst', 'icms_modbc',
        'icms_vbc', 'icms_picms', 'icms_predbc',
        'ipi_cst', 'ipi_aliquot',
        'pis_cst', 'cofins_cst', 'pis_aliquot', 'cofins_aliquot',
        'fiscal_classification',
        'avg_daily_consumption', 'safety_stock', 'reorder_point', 'last_consumption_calculated_at',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'fractional_cost_price' => 'decimal:4',
        'fractional_sale_price' => 'decimal:4',
        'package_quantity' => 'decimal:4',
        'stock' => 'decimal:4',
        'allows_fractional' => 'boolean',
        'requires_container_tracking' => 'boolean',
        'opened_use_days' => 'integer',
        'reconstituted_use_days' => 'integer',
        'reapplication_interval' => 'integer',
        'expiration_date' => 'date',
        'is_active' => 'boolean',
        'ibpt_percentage' => 'decimal:2',
        'weight_kg' => 'decimal:3',
        'icms_vbc' => 'decimal:2',
        'icms_picms' => 'decimal:2',
        'icms_predbc' => 'decimal:2',
        'ipi_aliquot' => 'decimal:2',
        'pis_aliquot' => 'decimal:2',
        'cofins_aliquot' => 'decimal:2',
        'avg_daily_consumption' => 'decimal:4',
        'safety_stock' => 'decimal:2',
        'reorder_point' => 'decimal:2',
        'last_consumption_calculated_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function protocols(): HasMany
    {
        return $this->hasMany(VaccineProtocol::class, 'product_id');
    }

    public function expiryAlerts(): HasMany
    {
        return $this->hasMany(ProductExpiryAlert::class);
    }

    public function getProductTypeLabelAttribute(): string
    {
        return self::PRODUCT_TYPES[$this->product_type] ?? ($this->category?->name ?? 'Geral');
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expiration_date !== null && $this->expiration_date->lt(today());
    }

    public function getDaysToExpiryAttribute(): ?int
    {
        if (!$this->expiration_date) {
            return null;
        }

        return (int) today()->diffInDays($this->expiration_date->copy()->startOfDay(), false);
    }

    public function getIsLowStockAttribute(): bool
    {
        return (float) ($this->stock ?? 0) <= (float) ($this->min_stock ?? 0);
    }

    public function getIsBelowReorderPointAttribute(): bool
    {
        return (float) ($this->reorder_point ?? 0) > 0 && (float) ($this->stock ?? 0) < (float) $this->reorder_point;
    }

    public function scopeNeedingReorder($query)
    {
        return $query->where('reorder_point', '>', 0)
            ->whereColumn('stock', '<', 'reorder_point')
            ->where('is_active', true);
    }

    public function scopeExpiringSoon($query, int $days = 30)
    {
        return $query->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', today()->addDays($days))
            ->whereDate('expiration_date', '>=', today())
            ->where('is_active', true);
    }

    public function scopeExpired($query)
    {
        return $query->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<', today())
            ->where('is_active', true);
    }

    public function getMarginAttribute(): float
    {
        $cost = (float) ($this->cost_price ?? 0);
        if ($cost <= 0 || $this->sale_price === null) {
            return 0.0;
        }
        return (((float) $this->sale_price - $cost) / $cost) * 100;
    }
}
