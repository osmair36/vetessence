<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::deleting(function (Product $product) {
            if ($product->isForceDeleting()) {
                return;
            }

            $dirty = false;
            if (!empty($product->sku) && !str_contains($product->sku, '-del-')) {
                $suffix = '-del-' . $product->id;
                $base = mb_substr($product->sku, 0, max(1, 50 - strlen($suffix)));
                $product->sku = $base . $suffix;
                $dirty = true;
            }
            if ($product->is_active) {
                $product->is_active = false;
                $dirty = true;
            }
            if (Schema::hasColumn('products', 'available_online') && $product->available_online) {
                $product->available_online = false;
                $dirty = true;
            }
            if ($dirty) {
                $product->saveQuietly();
            }

            // Limpa apenas alertas ativos e reservas/carrinhos temporários — preserva 100% do histórico!
            if (Schema::hasTable('product_expiry_alerts')) {
                DB::table('product_expiry_alerts')->where('product_id', $product->id)->delete();
            }
            if (Schema::hasTable('portal_cart_items')) {
                DB::table('portal_cart_items')->where('product_id', $product->id)->delete();
            }
            if (Schema::hasTable('online_stock_reservations')) {
                DB::table('online_stock_reservations')->where('product_id', $product->id)->delete();
            }
        });
    }

    public const PRODUCT_TYPES = [
        'vaccine' => 'Vacina',
        'dewormer' => 'Vermífugo',
        'antiparasitic' => 'Antiparasitário',
        'medication' => 'Medicamento',
        'food' => 'Ração / Nutrição',
        'accessory' => 'Acessório',
        'other' => 'Outro',
    ];

    public const SCHEDULE_SINGLE = 'single';
    public const SCHEDULE_FIXED_SERIES = 'fixed_series';
    public const SCHEDULE_RECURRING = 'recurring';
    public const SCHEDULE_SERIES_THEN_BOOSTER = 'series_then_booster';

    public const SCHEDULE_MODES = [
        self::SCHEDULE_SINGLE => 'Dose única (sem reaplicação)',
        self::SCHEDULE_FIXED_SERIES => 'Série finita de doses (ex.: 3 doses e encerra)',
        self::SCHEDULE_SERIES_THEN_BOOSTER => 'Série inicial + reforço periódico (ex.: 3 doses + anual)',
        self::SCHEDULE_RECURRING => 'Uso recorrente contínuo (ex.: a cada 35 dias)',
    ];

    protected $fillable = [
        'category_id', 'supplier_id', 'product_type', 'sku', 'barcode', 'batch_number',
        'lot_number', 'name', 'manufacturer', 'description', 'unit', 'cost_price',
        'sale_price', 'fractional_cost_price', 'fractional_sale_price', 'stock', 'min_stock', 'max_stock',
        'stock_unit', 'dispensing_unit', 'package_quantity', 'allows_fractional',
        'requires_container_tracking', 'opened_use_days', 'reconstituted_use_days',
        'active_ingredient', 'presentation', 'usage_instructions',
        'target_species', 'reapplication_interval', 'reapplication_unit',
        'dose_schedule_mode', 'total_doses', 'booster_interval_value',
        'booster_interval_unit', 'auto_schedule_remaining_doses',
        'expiration_date', 'is_active', 'available_online', 'online_image',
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
        'total_doses' => 'integer',
        'booster_interval_value' => 'integer',
        'auto_schedule_remaining_doses' => 'boolean',
        'expiration_date' => 'date',
        'is_active' => 'boolean',
        'available_online' => 'boolean',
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
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function scopeAvailableOnline($query)
    {
        return $query->where('is_active', true)->where('available_online', true);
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

    public function getResolvedScheduleModeAttribute(): ?string
    {
        if (!empty($this->dose_schedule_mode)) {
            return $this->dose_schedule_mode;
        }
        if (($this->total_doses ?? 0) > 1 && ($this->reapplication_interval ?? 0) > 0 && !empty($this->reapplication_unit)) {
            if (($this->booster_interval_value ?? 0) > 0 && !empty($this->booster_interval_unit)) {
                return self::SCHEDULE_SERIES_THEN_BOOSTER;
            }
            return self::SCHEDULE_FIXED_SERIES;
        }
        if (($this->reapplication_interval ?? 0) > 0 && !empty($this->reapplication_unit)) {
            return self::SCHEDULE_RECURRING;
        }
        return null;
    }

    public function getDoseScheduleSummaryAttribute(): ?string
    {
        $mode = $this->resolved_schedule_mode;
        if (!$mode) {
            return null;
        }

        $fmt = function (?int $v, ?string $u): string {
            if (!$v || !$u) return '';
            return match ($u) {
                'days' => $v === 1 ? '1 dia' : "{$v} dias",
                'weeks' => $v === 1 ? '1 semana' : "{$v} semanas",
                'months' => $v === 1 ? '1 mês' : "{$v} meses",
                default => "{$v} {$u}",
            };
        };

        $intLabel = $fmt($this->reapplication_interval, $this->reapplication_unit);
        $boosterLabel = $fmt($this->booster_interval_value, $this->booster_interval_unit);

        return match ($mode) {
            self::SCHEDULE_SINGLE => 'Dose única',
            self::SCHEDULE_FIXED_SERIES => ($this->total_doses ?: 1) . ' doses' . ($intLabel ? " a cada {$intLabel}" : ''),
            self::SCHEDULE_SERIES_THEN_BOOSTER => ($this->total_doses ?: 1) . ' doses'
                . ($intLabel ? " a cada {$intLabel}" : '')
                . ($boosterLabel ? " + reforço a cada {$boosterLabel}" : ''),
            self::SCHEDULE_RECURRING => 'Recorrente' . ($intLabel ? " a cada {$intLabel}" : ''),
            default => null,
        };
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

    public function getFormattedStockAttribute(): string
    {
        $value = (float) ($this->stock ?? 0);
        if (abs($value - round($value)) < 0.00005) {
            return number_format(round($value), 0, ',', '.');
        }

        return rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');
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
