<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductExpiryAlert extends Model
{
    use HasFactory;

    public const STAGE_1 = 'stage_1';
    public const STAGE_2 = 'stage_2';
    public const STAGE_3 = 'stage_3';
    public const STAGE_EXPIRED = 'expired';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'product_id',
        'expiration_date',
        'alert_stage',
        'days_before',
        'triggered_at',
        'status',
        'acknowledged_at',
        'acknowledged_by_user_id',
        'notes',
        'branch_id',
    ];

    protected $casts = [
        'expiration_date' => 'date',
        'triggered_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'days_before' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_user_id');
    }

    public function getStageLabelAttribute(): string
    {
        return match ($this->alert_stage) {
            self::STAGE_1 => '1º Aviso' . ($this->days_before !== null ? " ({$this->days_before}d antes)" : ''),
            self::STAGE_2 => '2º Aviso' . ($this->days_before !== null ? " ({$this->days_before}d antes)" : ''),
            self::STAGE_3 => '3º Aviso' . ($this->days_before !== null ? " ({$this->days_before}d antes)" : ''),
            self::STAGE_EXPIRED => 'Produto Vencido',
            default => ucfirst((string) $this->alert_stage),
        };
    }

    public function getStageBadgeAttribute(): string
    {
        return match ($this->alert_stage) {
            self::STAGE_EXPIRED => 'danger',
            self::STAGE_3 => 'danger',
            self::STAGE_2 => 'warning',
            self::STAGE_1 => 'info',
            default => 'secondary',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Ativo',
            self::STATUS_ACKNOWLEDGED => 'Ciente',
            self::STATUS_RESOLVED => 'Resolvido',
            default => ucfirst((string) $this->status),
        };
    }
}
