<?php

namespace App\Models;

use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeightRecord extends Model
{
    use HasFactory, BranchScoped;

    public const CONTEXTS = [
        'consulta' => 'Consulta',
        'triagem' => 'Triagem',
        'vacinacao' => 'Vacinação',
        'internacao' => 'Internação',
        'cirurgia' => 'Cirurgia / Pré-anestésico',
        'banho_tosa' => 'Banho & Tosa',
        'outro' => 'Outro',
    ];

    protected $fillable = [
        'pet_id', 'weight', 'variation_kg', 'variation_percent', 'alert_level',
        'bcs', 'measurement_date', 'context', 'medical_record_id', 'appointment_id',
        'measured_by', 'notes', 'branch_id',
    ];

    protected $casts = [
        'measurement_date' => 'date',
        'weight' => 'decimal:3',
        'variation_kg' => 'decimal:3',
        'variation_percent' => 'decimal:2',
    ];

    public function pet(): BelongsTo { return $this->belongsTo(Pet::class); }
    public function measuredBy(): BelongsTo { return $this->belongsTo(User::class, 'measured_by'); }
    public function medicalRecord(): BelongsTo { return $this->belongsTo(MedicalRecord::class); }
    public function appointment(): BelongsTo { return $this->belongsTo(Appointment::class); }

    public function contextLabel(): string
    {
        return self::CONTEXTS[$this->context ?? 'consulta'] ?? ucfirst((string) $this->context);
    }
}
