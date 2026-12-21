<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorAccountEntry extends Model
{
    public const TYPE_CREDIT_DEPOSIT = 'credit_deposit';
    public const TYPE_CREDIT_USE = 'credit_use';
    public const TYPE_AUTHORIZED_DEBIT = 'authorized_debit';
    public const TYPE_DEBIT_SETTLEMENT = 'debit_settlement';
    public const TYPE_REFUND_CREDIT = 'refund_credit';
    public const TYPE_ADJUSTMENT_CREDIT = 'adjustment_credit';
    public const TYPE_ADJUSTMENT_DEBIT = 'adjustment_debit';

    public const DIRECTION_CREDIT = 'credit';
    public const DIRECTION_DEBIT = 'debit';

    protected $fillable = [
        'tutor_id',
        'branch_id',
        'pet_id',
        'invoice_id',
        'invoice_payment_id',
        'invoice_refund_id',
        'cash_session_id',
        'user_id',
        'authorized_by',
        'type',
        'direction',
        'amount',
        'signed_amount',
        'balance_after',
        'payment_method',
        'description',
        'justification',
        'idempotency_key',
        'occurred_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'signed_amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Lançamentos da conta-corrente do tutor são imutáveis. Registre um ajuste compensatório.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Lançamentos da conta-corrente do tutor não podem ser excluídos.');
        });
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withoutBranch();
    }

    public function invoicePayment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class);
    }

    public function invoiceRefund(): BelongsTo
    {
        return $this->belongsTo(InvoiceRefund::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_CREDIT_DEPOSIT => 'Crédito Antecipado',
            self::TYPE_CREDIT_USE => 'Uso de Crédito',
            self::TYPE_AUTHORIZED_DEBIT => 'Débito Autorizado',
            self::TYPE_DEBIT_SETTLEMENT => 'Quitação de Débito',
            self::TYPE_REFUND_CREDIT => 'Estorno em Crédito',
            self::TYPE_ADJUSTMENT_CREDIT => 'Ajuste a Crédito',
            self::TYPE_ADJUSTMENT_DEBIT => 'Ajuste a Débito',
            default => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };
    }
}
