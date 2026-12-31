<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BranchScoped;
use App\Traits\DigitalSignable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\SchemaCache as Schema;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prescription extends Model
{
    use HasFactory, BranchScoped, DigitalSignable, SoftDeletes;

    public const TYPE_SIMPLE = 'simple';
    public const TYPE_CONTROLLED = 'controlled';

    protected $attributes = [
        'shared_with_tutor' => false,
    ];

    protected $fillable = [
        'prescription_number', 'medical_record_id', 'pet_id', 'tutor_id', 'vet_id',
        'prescription_date', 'prescription_type', 'general_instructions', 'validity_days',
        'buyer_name', 'buyer_document', 'buyer_address', 'buyer_phone',
        'pet_snapshot', 'tutor_snapshot',
        'medication', 'dosage', 'unit', 'frequency', 'duration', 'route', 'instructions',
        'created_by', 'notes', 'verification_hash', 'verified_at',
        'content_hash', 'digital_signature', 'signed_at', 'branch_id',
        'shared_with_tutor', 'shared_at', 'shared_by',
    ];

    protected $casts = [
        'prescription_date' => 'date',
        'signed_at' => 'datetime',
        'verified_at' => 'datetime',
        'pet_snapshot' => 'array',
        'tutor_snapshot' => 'array',
        'shared_with_tutor' => 'boolean',
        'shared_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($prescription) {
            if (empty($prescription->verification_hash)) {
                $raw = ($prescription->medication ?? '') . '|' . ($prescription->dosage ?? '') . '|' . now()->toDateTimeString() . '|' . uniqid();
                $prescription->verification_hash = hash('sha256', $raw);
            }
            if (Schema::hasColumn('prescriptions', 'prescription_number') && empty($prescription->prescription_number)) {
                $prescription->prescription_number = static::generateNumber();
            }
        });
    }

    public static function generateNumber(): string
    {
        $prefix = 'REC-' . date('Ymd') . '-';
        if (!Schema::hasColumn('prescriptions', 'prescription_number')) {
            return $prefix . '0001';
        }
        $last = static::withoutGlobalScopes()
            ->where('prescription_number', 'like', $prefix . '%')
            ->orderByDesc('prescription_number')
            ->value('prescription_number');

        $nextSeq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class)->withTrashed();
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function controlledSubstanceLogs(): HasMany
    {
        return $this->hasMany(ControlledSubstanceLog::class, 'prescription_id');
    }

    public function getIsControlledAttribute(): bool
    {
        if (($this->prescription_type ?? self::TYPE_SIMPLE) === self::TYPE_CONTROLLED) {
            return true;
        }
        if (array_key_exists('controlled_substance_logs_exists', $this->attributes)) {
            return (bool) $this->attributes['controlled_substance_logs_exists'];
        }
        if ($this->relationLoaded('controlledSubstanceLogs')) {
            return $this->controlledSubstanceLogs->isNotEmpty();
        }
        return $this->controlledSubstanceLogs()->exists();
    }

    public function getResolvedPetAttribute(): ?Pet
    {
        return $this->pet ?? $this->medicalRecord?->pet;
    }

    public function getResolvedTutorAttribute(): ?Tutor
    {
        return $this->tutor ?? $this->resolved_pet?->tutors?->first();
    }

    public function getResolvedVetAttribute(): ?User
    {
        return $this->vet ?? $this->medicalRecord?->vet ?? $this->creator;
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->is_controlled ? 'Controle Especial' : 'Receita Simples';
    }

    public function getVerifyUrlAttribute(): string
    {
        return url("/r/{$this->verification_hash}");
    }
}
