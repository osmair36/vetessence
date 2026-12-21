<?php

namespace App\Models;

use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    use HasFactory, BranchScoped;

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_CASH = 'dinheiro';
    public const METHOD_PIX = 'pix';
    public const METHOD_DEBIT = 'cartao_debito';
    public const METHOD_CREDIT = 'cartao_credito';
    public const METHOD_BOLETO = 'boleto';
    public const METHOD_TRANSFER = 'transferencia';
    public const METHOD_CONVENIO = 'convenio';
    public const METHOD_TUTOR_CREDIT = 'credito_tutor';
    public const METHOD_TUTOR_ACCOUNT_DEBIT = 'conta_corrente';
    public const METHOD_OTHER = 'outro';

    protected $fillable = [
        'invoice_id',
        'branch_id',
        'cash_session_id',
        'received_by',
        'payment_gateway_id',
        'method',
        'amount',
        'amount_received',
        'change_amount',
        'installments',
        'status',
        'gateway_reference',
        'nsu',
        'card_brand',
        'idempotency_key',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'installments' => 'integer',
        'paid_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function getMethodLabelAttribute(): string
    {
        return match ($this->method) {
            self::METHOD_CASH => 'Dinheiro',
            self::METHOD_PIX => 'PIX',
            self::METHOD_DEBIT => 'Cartão de Débito',
            self::METHOD_CREDIT => 'Cartão de Crédito',
            self::METHOD_BOLETO => 'Boleto',
            self::METHOD_TRANSFER => 'Transferência',
            self::METHOD_CONVENIO => 'Convênio',
            self::METHOD_TUTOR_CREDIT => 'Crédito do Tutor',
            self::METHOD_TUTOR_ACCOUNT_DEBIT => 'Conta-Corrente (Débito)',
            default => 'Outro',
        };
    }
}
