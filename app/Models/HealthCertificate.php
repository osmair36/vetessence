<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthCertificate extends Model
{
    use HasFactory, BranchScoped;

    protected $attributes = [
        'shared_with_tutor' => false,
    ];

    protected $fillable = [
        'certificate_number', 'pet_id', 'type', 'destination',
        'issuer_vet_id', 'issue_date', 'expiration_date',
        'clinical_notes', 'is_export', 'status',
        'pdf_generated_at', 'notes',
        'cvi_number', 'destination_country', 'transport_mode',
        'embarkation_date', 'crmv_emitter', 'requirements_checklist',
        'is_cvi', 'approved_by', 'branch_id', 'shared_with_tutor', 'shared_at', 'shared_by',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'expiration_date' => 'date',
        'is_export' => 'boolean',
        'is_cvi' => 'boolean',
        'pdf_generated_at' => 'datetime',
        'requirements_checklist' => 'array',
        'embarkation_date' => 'date',
        'shared_with_tutor' => 'boolean',
        'shared_at' => 'datetime',
    ];

    public const DEFAULT_VALIDITY_DAYS = 10;

    public const VALIDITY_PRESETS = [10, 30, 60];

    public const TYPES = [
        'domestic' => 'Nacional',
        'international' => 'Internacional',
        'boarding' => 'Hospedagem / Creche',
        'exhibition' => 'Exposição / Evento',
        'other' => 'Outro',
    ];

    public const STATUSES = [
        'draft' => 'Rascunho',
        'issued' => 'Emitido',
        'cancelled' => 'Cancelado',
        'expired' => 'Expirado',
    ];

    public function pet(): BelongsTo { return $this->belongsTo(Pet::class); }
    public function issuerVet(): BelongsTo { return $this->belongsTo(User::class, 'issuer_vet_id'); }
    public function approvedBy(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function getTypeLabelAttribute(): string
    {
        $key = mb_strtolower(trim((string) ($this->type ?? '')));
        return self::TYPES[$key] ?? ($this->type ? ucfirst($this->type) : '-');
    }

    public function getStatusLabelAttribute(): string
    {
        $key = mb_strtolower(trim((string) ($this->status ?? '')));
        return self::STATUSES[$key] ?? ($this->status ? ucfirst($this->status) : '-');
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'issued' => 'success',
            'draft' => 'secondary',
            'cancelled' => 'danger',
            'expired' => 'warning',
            default => 'light',
        };
    }

    public function getFormattedDestinationAttribute(): string
    {
        $raw = trim((string) ($this->destination ?? ''));
        if ($raw === '') {
            return '-';
        }

        if (in_array(mb_strtolower($raw), ['brazil', 'brasil'], true)) {
            return 'Brasil';
        }

        return $raw;
    }

    public function getValidityDaysAttribute(): ?int
    {
        if (!$this->issue_date || !$this->expiration_date) {
            return null;
        }

        return (int) $this->issue_date->copy()->startOfDay()->diffInDays(
            $this->expiration_date->copy()->startOfDay(),
            false
        );
    }

    public static function generateNumber(): string
    {
        $year = now()->year;
        $last = static::withoutGlobalScopes()
            ->whereYear('created_at', $year)
            ->orderByDesc('id')
            ->first();
        $seq = $last ? (int) substr($last->certificate_number, 3, 4) + 1 : 1;
        return sprintf('HC-%04d/%d', $seq, $year);
    }
}
