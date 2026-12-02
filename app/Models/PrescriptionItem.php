<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'prescription_id', 'sort_order',
        'product_id', 'drug_formulary_id', 'controlled_substance_id',
        'medication_name', 'presentation', 'concentration',
        'posology_mode', 'dosage', 'unit', 'frequency', 'duration',
        'route', 'quantity', 'free_text_posology', 'generated_posology',
        'instructions',
    ];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function drugFormulary(): BelongsTo
    {
        return $this->belongsTo(DrugFormulary::class);
    }

    public function controlledSubstance(): BelongsTo
    {
        return $this->belongsTo(ControlledSubstance::class);
    }

    /**
     * Gera descrição legível da posologia a partir dos campos estruturados ou retorna o texto livre.
     */
    public function buildPosologyText(): string
    {
        if ($this->posology_mode === 'free_text' && trim((string) $this->free_text_posology) !== '') {
            return trim((string) $this->free_text_posology);
        }

        $parts = [];
        $dosePart = trim(implode(' ', array_filter([$this->dosage, $this->unit])));
        if ($dosePart !== '') {
            $parts[] = 'Administrar ' . $dosePart;
        }
        if (trim((string) $this->route) !== '') {
            $parts[] = 'por via ' . trim((string) $this->route);
        }
        if (trim((string) $this->frequency) !== '') {
            $parts[] = trim((string) $this->frequency);
        }
        if (trim((string) $this->duration) !== '') {
            $parts[] = 'durante ' . trim((string) $this->duration);
        }

        if (!empty($parts)) {
            return implode(', ', $parts) . '.';
        }

        return trim((string) ($this->free_text_posology ?: $this->generated_posology ?: ''));
    }

    public function getDisplayHeaderAttribute(): string
    {
        $parts = [$this->medication_name];
        if (!empty($this->concentration)) {
            $parts[] = $this->concentration;
        }
        if (!empty($this->presentation)) {
            $parts[] = '(' . $this->presentation . ')';
        }
        return implode(' ', $parts);
    }
}
