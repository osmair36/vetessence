<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceTable extends Model
{
    public const SCOPE_GENERAL = 'general';
    public const SCOPE_BRANCH = 'branch';
    public const SCOPE_CUSTOMER_GROUP = 'customer_group';
    public const SCOPE_CONVENIO = 'convenio';
    public const SCOPE_CHANNEL = 'channel';

    protected $fillable = [
        'branch_id',
        'convenio_id',
        'customer_group_id',
        'name',
        'code',
        'scope',
        'channel',
        'priority',
        'starts_at',
        'ends_at',
        'is_active',
        'description',
        'created_by',
    ];

    protected $casts = [
        'priority' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(Convenio::class);
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceTableItem::class);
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

    public function scopeLabel(): string
    {
        return match ($this->scope) {
            self::SCOPE_CONVENIO => 'Convênio',
            self::SCOPE_CUSTOMER_GROUP => 'Grupo de Clientes',
            self::SCOPE_BRANCH => 'Filial',
            self::SCOPE_CHANNEL => 'Canal',
            default => 'Geral',
        };
    }
}
