<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DrugFormulary extends Model
{
    use HasFactory;

    protected $table = 'drug_formulary';

    protected $fillable = [
        'drug', 'species', 'dosage_mg_kg', 'min_dosage_mg_kg', 'max_dosage_mg_kg', 'dose_unit',
        'max_dose', 'route', 'frequency', 'default_duration', 'notes',
        'contraindications', 'species_warnings', 'bibliographic_source',
        'editorial_status', 'version', 'technical_responsible_id',
        'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at',
        'is_active',
    ];

    protected $casts = [
        'dosage_mg_kg' => 'decimal:2',
        'min_dosage_mg_kg' => 'decimal:4',
        'max_dosage_mg_kg' => 'decimal:4',
        'max_dose' => 'decimal:2',
        'version' => 'integer',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function technicalResponsible(): BelongsTo { return $this->belongsTo(User::class, 'technical_responsible_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function revisions(): MorphMany
    {
        return $this->morphMany(ClinicalContentRevision::class, 'revisable')->orderByDesc('version');
    }

    public function scopeForSpecies($q, $species) { return $q->whereRaw('LOWER(species) = ?', [mb_strtolower(trim((string) $species))]); }
    public function scopeActive($q) { return $q->where('is_active', true); }
    public function scopeApproved($q) { return $q->where('editorial_status', ClinicalLibraryEntry::STATUS_APPROVED)->where('is_active', true); }

    public function statusLabel(): string
    {
        return ClinicalLibraryEntry::STATUS_LABELS[$this->editorial_status ?? 'approved'] ?? ucfirst((string) $this->editorial_status);
    }

    /**
     * Calcula dose veterinária exclusivamente a partir da entrada cadastrada para a espécie solicitada.
     * Nunca inventa dose humana nem faz fallback entre espécies.
     */
    public static function calculateDose($drugId, $weightKg, $species): ?array
    {
        $weight = (float) $weightKg;
        if ($weight <= 0) {
            return null;
        }

        $entry = static::where('id', $drugId)
            ->whereRaw('LOWER(species) = ?', [mb_strtolower(trim((string) $species))])
            ->first();

        if (!$entry) {
            return null;
        }

        $rawDose = $weight * (float) $entry->dosage_mg_kg;
        $maxDoseExceeded = false;
        $finalDose = $rawDose;
        if ($entry->max_dose && $rawDose > (float) $entry->max_dose) {
            $maxDoseExceeded = true;
            $finalDose = (float) $entry->max_dose;
        }

        $minDose = $entry->min_dosage_mg_kg !== null ? round($weight * (float) $entry->min_dosage_mg_kg, 2) : null;
        $maxRangeDose = $entry->max_dosage_mg_kg !== null ? round($weight * (float) $entry->max_dosage_mg_kg, 2) : null;

        return [
            'drug_id' => $entry->id,
            'drug' => $entry->drug,
            'species' => $entry->species,
            'weight_kg' => $weight,
            'dosage_mg_kg' => (float) $entry->dosage_mg_kg,
            'dose_unit' => $entry->dose_unit ?: 'mg/kg',
            'raw_calculated_dose_mg' => round($rawDose, 2),
            'calculated_dose_mg' => round($finalDose, 2),
            'min_calculated_dose_mg' => $minDose,
            'max_calculated_dose_mg' => $maxRangeDose,
            'max_dose' => $entry->max_dose !== null ? (float) $entry->max_dose : null,
            'max_dose_exceeded' => $maxDoseExceeded,
            'route' => $entry->route,
            'frequency' => $entry->frequency,
            'default_duration' => $entry->default_duration,
            'contraindications' => $entry->contraindications,
            'species_warnings' => $entry->species_warnings,
            'bibliographic_source' => $entry->bibliographic_source,
            'editorial_status' => $entry->editorial_status ?? 'approved',
            'notes' => $entry->notes,
        ];
    }
}
