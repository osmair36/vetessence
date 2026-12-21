<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceRefund extends Model
{
    use HasFactory, BranchScoped, Auditable;

    public const TYPE_CANCEL = 'cancel';
    public const TYPE_REFUND = 'refund';
    public const TYPE_RETURN = 'return';

    protected $fillable = [
        'invoice_id',
        'branch_id',
        'cash_session_id',
        'processed_by',
        'type',
        'total_refunded',
        'reason',
        'restock_items',
        'commission_reversed',
        'fiscal_action_status',
        'fiscal_notes',
        'idempotency_key',
        'refunded_at',
    ];

    protected $casts = [
        'total_refunded' => 'decimal:2',
        'restock_items' => 'boolean',
        'commission_reversed' => 'boolean',
        'refunded_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceRefundItem::class);
    }
}
