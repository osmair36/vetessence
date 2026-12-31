<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Scopes\BranchScope;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Invoice extends Model
{
    use HasFactory, BranchScoped;

    protected $fillable = [
        'invoice_number', 'idempotency_key', 'tutor_id', 'pet_id',
        'subtotal', 'discount', 'discount_authorized_by', 'discount_reason',
        'total', 'refunded_amount', 'status', 'origin', 'due_date',
        'paid_at', 'cancelled_at', 'cancelled_by', 'cancellation_reason',
        'payment_method', 'payment_proof', 'pix_code',
        'pix_expiration', 'convenio_discount', 'notes', 'user_id', 'cash_session_id', 'branch_id',
        'nfse_status', 'nfse_invoice_id', 'nfe_status', 'nfe_invoice_id', 'medical_record_id',
        'gateway_id', 'gateway_transaction_id', 'gateway_status', 'gateway_paid_at',
        'boarding_id', 'convenio_subscription_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'pix_expiration' => 'datetime',
        'gateway_paid_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
    ];

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function appointments(): BelongsToMany
    {
        return $this->belongsToMany(Appointment::class, 'appointment_invoice')
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(InvoiceRefund::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function discountAuthorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_authorized_by');
    }

    public function paidAmount(): float
    {
        $confirmedPayments = (float) $this->payments()
            ->withoutGlobalScope(BranchScope::class)
            ->where('status', InvoicePayment::STATUS_CONFIRMED)
            ->sum('amount');

        if ($confirmedPayments > 0) {
            return round($confirmedPayments, 2);
        }

        return $this->status === 'paid' ? round((float) $this->total, 2) : 0.0;
    }

    public function remainingAmount(): float
    {
        return round(max(0.0, (float) $this->total - $this->paidAmount()), 2);
    }

    public function nfseInvoice()
    {
        return $this->belongsTo(NfseInvoice::class);
    }

    public function nfeInvoice()
    {
        return $this->belongsTo(NfeInvoice::class);
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class)->withTrashed();
    }

    public function boarding(): BelongsTo
    {
        return $this->belongsTo(Boarding::class, 'boarding_id');
    }

    public function convenioSubscription(): BelongsTo
    {
        return $this->belongsTo(ConvenioSubscription::class, 'convenio_subscription_id');
    }

    public static function generateNumber(): string
    {
        $prefix = 'FAT';
        $year = date('Y');
        $pattern = sprintf('%s-%s-%%', $prefix, $year);

        $last = self::withoutGlobalScope(BranchScope::class)
            ->where('invoice_number', 'like', $pattern)
            ->lockForUpdate()
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $sequence = $last ? ((int) substr($last, -6)) + 1 : 1;

        while (true) {
            $candidate = sprintf('%s-%s-%06d', $prefix, $year, $sequence);
            $exists = self::withoutGlobalScope(BranchScope::class)
                ->where('invoice_number', $candidate)
                ->exists();
            if (!$exists) {
                return $candidate;
            }
            $sequence++;
        }
    }

    public function generatePixCode(): array
    {
        if (!$this->pix_code || !$this->pix_expiration || $this->pix_expiration->isPast() || !str_starts_with($this->pix_code, '00020126')) {
            $txid = str_replace(['-', ' '], '', $this->invoice_number);
            $pixService = app(\App\Services\PixService::class);
            $qrcode = $pixService->generateQRCode((float) $this->total, $txid);
            
            $this->pix_code = $qrcode['payload'];
            $this->pix_expiration = now()->addDays(7);
            $this->save();
            
            return $qrcode;
        }
        
        return [
            'payload' => $this->pix_code,
            'qrcode_base64' => $this->getQRCodeBase64(),
        ];
    }

    public function getQRCodeBase64(): string
    {
        if (empty($this->pix_code)) {
            return '';
        }
        
        $pixService = app(\App\Services\PixService::class);
        return $pixService->generateQRCodeFromPayload($this->pix_code);
    }

    public function onlineOrder(): HasOne
    {
        return $this->hasOne(OnlineOrder::class, 'invoice_id');
    }

    public function isPixExpired(): bool
    {
        return $this->pix_expiration && $this->pix_expiration->isPast();
    }
}
