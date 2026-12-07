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
        'posology_mode', 'dosage', 'unit', 'frequency', 'frequency_hours',
        'duration', 'duration_days',
        'route', 'quantity', 'free_text_posology', 'generated_posology',
        'instructions',
    ];

    protected $casts = [
        'frequency_hours' => 'integer',
        'duration_days' => 'integer',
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
     * Normaliza unidade singular/plural de acordo com a quantidade informada.
     */
    public static function formatDoseWithUnit(?string $dosage, ?string $unit): string
    {
        $d = trim((string) ($dosage ?? ''));
        $u = trim((string) ($unit ?? ''));

        if ($d === '' && $u === '') {
            return '';
        }

        if ($u === '') {
            return $d;
        }

        // Remove sufixos "(s)" artificiais como "comprimido(s)" -> "comprimido" / "comprimidos"
        $numericDose = null;
        $normalizedNum = str_replace(',', '.', $d);
        if (is_numeric($normalizedNum)) {
            $numericDose = (float) $normalizedNum;
        }

        if (preg_match('/^(.+)\(s\)$/iu', $u, $m)) {
            $singular = $m[1];
            $u = ($numericDose !== null && $numericDose <= 1.0) ? $singular : $singular . 's';
        } elseif ($numericDose !== null && $numericDose > 1.0) {
            $pluralMap = [
                'comprimido' => 'comprimidos',
                'cápsula' => 'cápsulas',
                'capsula' => 'cápsulas',
                'gota' => 'gotas',
                'ampola' => 'ampolas',
                'sachê' => 'sachês',
                'sache' => 'sachês',
                'dose' => 'doses',
                'unidade' => 'unidades',
                'borrifada' => 'borrifadas',
                'aplicação' => 'aplicações',
            ];
            $lowerU = mb_strtolower($u);
            if (isset($pluralMap[$lowerU])) {
                $u = $pluralMap[$lowerU];
            }
        }

        return trim($d . ' ' . $u);
    }

    /**
     * Normaliza frequência em horas ou texto descritivo (sem inventar dados ausentes).
     */
    public static function formatFrequency(?string $frequency, ?int $frequencyHours = null): string
    {
        if ($frequencyHours !== null && $frequencyHours > 0) {
            return 'a cada ' . $frequencyHours . ($frequencyHours === 1 ? ' hora' : ' horas');
        }

        $raw = trim((string) ($frequency ?? ''));
        if ($raw === '') {
            return '';
        }

        // Valor numérico puro: "24", "12", "8" -> "a cada 24 horas"
        if (preg_match('/^(\d+)\s*(?:h|hs|hr|hrs|hora|horas)?$/iu', $raw, $m)) {
            $h = (int) $m[1];
            if ($h > 0) {
                return 'a cada ' . $h . ($h === 1 ? ' hora' : ' horas');
            }
        }

        // Padrão "24/24", "12/12h", "8/8 horas" -> "a cada 24 horas"
        if (preg_match('/^(\d+)\s*\/\s*\1\s*(?:h|hs|hr|hrs|hora|horas)?$/iu', $raw, $m)) {
            $h = (int) $m[1];
            if ($h > 0) {
                return 'a cada ' . $h . ($h === 1 ? ' hora' : ' horas');
            }
        }

        return $raw;
    }

    /**
     * Normaliza duração em dias ou texto descritivo (sem inventar dados ausentes).
     */
    public static function formatDuration(?string $duration, ?int $durationDays = null): string
    {
        if ($durationDays !== null && $durationDays > 0) {
            return 'durante ' . $durationDays . ($durationDays === 1 ? ' dia' : ' dias');
        }

        $raw = trim((string) ($duration ?? ''));
        if ($raw === '') {
            return '';
        }

        // Valor numérico puro: "5", "7", "3" -> "durante 5 dias"
        if (preg_match('/^(\d+)$/', $raw, $m)) {
            $days = (int) $m[1];
            if ($days > 0) {
                return 'durante ' . $days . ($days === 1 ? ' dia' : ' dias');
            }
        }

        // Já começa com "durante" ou "por"
        if (preg_match('/^(?:durante|por)\s+/iu', $raw)) {
            return $raw;
        }

        return 'durante ' . $raw;
    }

    /**
     * Normaliza via de administração para leitura natural na prescrição.
     */
    public static function formatRoute(?string $route): string
    {
        $raw = trim((string) ($route ?? ''));
        if ($raw === '') {
            return '';
        }

        $clean = trim((string) preg_replace('/\s*\([A-Z]{2,4}\)\s*$/u', '', $raw));
        $lower = mb_strtolower($clean !== '' ? $clean : $raw);

        if (str_starts_with($lower, 'via ')) {
            return 'por ' . $lower;
        }

        return 'por via ' . $lower;
    }

    /**
     * Gera descrição legível e completa da posologia a partir dos campos estruturados
     * ou retorna o texto livre.
     * Ex.: "Administrar 1 comprimido por via oral a cada 24 horas durante 5 dias."
     */
    public function buildPosologyText(): string
    {
        if ($this->posology_mode === 'free_text' && trim((string) $this->free_text_posology) !== '') {
            return trim((string) $this->free_text_posology);
        }

        $segments = [];

        $dosePart = static::formatDoseWithUnit($this->dosage, $this->unit);
        if ($dosePart !== '') {
            $segments[] = 'Administrar ' . $dosePart;
        }

        $routePart = static::formatRoute($this->route);
        if ($routePart !== '') {
            $segments[] = $routePart;
        }

        $freqPart = static::formatFrequency($this->frequency, $this->frequency_hours);
        if ($freqPart !== '') {
            $segments[] = $freqPart;
        }

        $durPart = static::formatDuration($this->duration, $this->duration_days);
        if ($durPart !== '') {
            $segments[] = $durPart;
        }

        if (!empty($segments)) {
            return implode(' ', $segments) . '.';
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
