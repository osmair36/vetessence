<?php

namespace App\Models;

use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    use HasFactory, BranchScoped;

    public const TYPE_OPENING = 'opening';
    public const TYPE_SALE_IN = 'sale_in';
    public const TYPE_SUPPLY = 'supply';
    public const TYPE_BLEED = 'bleed';
    public const TYPE_EXPENSE_OUT = 'expense_out';
    public const TYPE_REFUND_OUT = 'refund_out';
    public const TYPE_CLOSING_ADJUSTMENT = 'closing_adjustment';

    protected $fillable = [
        'cash_session_id',
        'branch_id',
        'user_id',
        'invoice_id',
        'invoice_payment_id',
        'invoice_refund_id',
        'type',
        'payment_method',
        'amount',
        'description',
        'justification',
        'idempotency_key',
        'occurred_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoicePayment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class);
    }

    public function invoiceRefund(): BelongsTo
    {
        return $this->belongsTo(InvoiceRefund::class);
    }

    public function isInflow(): bool
    {
        return in_array($this->type, [self::TYPE_OPENING, self::TYPE_SALE_IN, self::TYPE_SUPPLY], true);
    }

    public function isOutflow(): bool
    {
        return in_array($this->type, [self::TYPE_BLEED, self::TYPE_EXPENSE_OUT, self::TYPE_REFUND_OUT], true);
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_OPENING => 'Abertura',
            self::TYPE_SALE_IN => 'Venda / Recebimento',
            self::TYPE_SUPPLY => 'Suprimento',
            self::TYPE_BLEED => 'Sangria',
            self::TYPE_EXPENSE_OUT => 'Saída / Despesa',
            self::TYPE_REFUND_OUT => 'Estorno / Devolução',
            self::TYPE_CLOSING_ADJUSTMENT => 'Ajuste de Fechamento',
            default => ucfirst($this->type),
        };
    }
}
