<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class InventoryCount extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'count_number',
        'branch_id',
        'category_id',
        'scope',
        'status',
        'started_by',
        'approved_by',
        'started_at',
        'submitted_at',
        'approved_at',
        'notes',
        'approval_notes',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public static function generateNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "INV-{$year}-";

        $last = DB::table('inventory_counts')
            ->where('count_number', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('count_number')
            ->value('count_number');

        $seq = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryCountItem::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => 'Em Contagem',
            self::STATUS_AWAITING_APPROVAL => 'Aguardando Aprovação',
            self::STATUS_APPROVED => 'Aprovado e Aplicado',
            self::STATUS_CANCELLED => 'Cancelado',
            default => ucfirst((string) $this->status),
        };
    }
}
