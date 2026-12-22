<?php

namespace App\Services\Clinical;

use App\Models\ClinicalLibraryEntry;
use App\Models\DrugFormulary;
use App\Services\DrugInteractionService;

class PharmacologyService
{
    public function __construct(
        private readonly DrugInteractionService $interactionService
    ) {}

    /**
     * Avalia uma lista de medicamentos de uma prescrição em tempo real:
     * - Verifica interações medicamentosas entre todos os itens;
     * - Calcula faixa posológica veterinária exclusivamente para a espécie informada (nunca inventa dose humana);
     * - Alerta sobredose (acima da dose máxima ou teto mg/kg), contraindicações, avisos de espécie e status editorial não aprovado.
     *
     * @param  array<int, array{name?: string, drug_formulary_id?: int|null, dose_mg?: float|null}>  $items
     */
    public function evaluatePrescription(array $items, ?string $species = null, ?float $weightKg = null): array
    {
        $drugNames = [];
        $itemEvaluations = [];
        $alerts = [];

        $normalizedSpecies = $species !== null && trim($species) !== '' ? trim($species) : null;
        $weight = ($weightKg !== null && $weightKg > 0) ? (float) $weightKg : null;

        foreach ($items as $idx => $item) {
            $name = trim((string) ($item['name'] ?? $item['medication_name'] ?? ''));
            $formularyId = !empty($item['drug_formulary_id']) ? (int) $item['drug_formulary_id'] : null;
            $prescribedDoseMg = isset($item['dose_mg']) && $item['dose_mg'] !== '' && $item['dose_mg'] !== null
                ? (float) $item['dose_mg']
                : null;

            $entry = null;
            if ($formularyId) {
                $entry = DrugFormulary::find($formularyId);
            } elseif ($name !== '' && $normalizedSpecies !== null) {
                $entry = DrugFormulary::active()
                    ->whereRaw('LOWER(drug) = ?', [mb_strtolower($name)])
                    ->whereRaw('LOWER(species) = ?', [mb_strtolower($normalizedSpecies)])
                    ->first();
            }

            if ($entry) {
                $drugNames[] = $entry->drug;
            } elseif ($name !== '') {
                $drugNames[] = $name;
            }

            // Verifica compatibilidade de espécie (nunca extrapola dose de outra espécie ou dose humana)
            if ($entry && $normalizedSpecies !== null && mb_strtolower($entry->species) !== mb_strtolower($normalizedSpecies)) {
                $alerts[] = [
                    'severity' => 'danger',
                    'code' => 'species_mismatch',
                    'drug' => $entry->drug,
                    'message' => "Fármaco \"{$entry->drug}\" cadastrado para {$entry->species}, não para {$normalizedSpecies}. Não há extrapolação automática de dose.",
                ];
                $entry = null;
            }

            if (!$entry) {
                $itemEvaluations[] = [
                    'index' => $idx,
                    'drug' => $name,
                    'matched_formulary' => false,
                    'message' => 'Sem referência posológica veterinária cadastrada para este fármaco/espécie (nenhuma dose estimada automaticamente).',
                ];
                continue;
            }

            if (($entry->editorial_status ?? 'approved') !== ClinicalLibraryEntry::STATUS_APPROVED) {
                $alerts[] = [
                    'severity' => 'warning',
                    'code' => 'editorial_not_approved',
                    'drug' => $entry->drug,
                    'message' => "Referência de \"{$entry->drug}\" está com status editorial \"{$entry->statusLabel()}\" (não aprovado por RT/CRMV).",
                ];
            }

            $calc = ($weight !== null && $normalizedSpecies !== null)
                ? DrugFormulary::calculateDose($entry->id, $weight, $entry->species)
                : null;

            if ($calc && !empty($calc['max_dose_exceeded'])) {
                $alerts[] = [
                    'severity' => 'warning',
                    'code' => 'max_dose_capped',
                    'drug' => $entry->drug,
                    'message' => sprintf(
                        '%s: dose bruta por peso (%.2f mg) excede a dose máxima recomendada (%.2f mg). Limitada ao teto de referência.',
                        $entry->drug,
                        $calc['raw_calculated_dose_mg'],
                        $calc['max_dose']
                    ),
                ];
            }

            if ($prescribedDoseMg !== null && $prescribedDoseMg > 0) {
                if ($entry->max_dose && $prescribedDoseMg > (float) $entry->max_dose) {
                    $alerts[] = [
                        'severity' => 'danger',
                        'code' => 'overdose_max_absolute',
                        'drug' => $entry->drug,
                        'message' => sprintf(
                            'ALERTA DE SOBRADOSE em %s: dose prescrita (%.2f mg) ultrapassa a dose máxima absoluta (%.2f mg).',
                            $entry->drug,
                            $prescribedDoseMg,
                            (float) $entry->max_dose
                        ),
                    ];
                } elseif ($calc && $calc['max_calculated_dose_mg'] !== null && $prescribedDoseMg > $calc['max_calculated_dose_mg']) {
                    $alerts[] = [
                        'severity' => 'danger',
                        'code' => 'overdose_weight_range',
                        'drug' => $entry->drug,
                        'message' => sprintf(
                            'ALERTA DE DOSE ACIMA DA FAIXA em %s: dose prescrita (%.2f mg) excede o teto por peso (%.2f mg para %.2f kg).',
                            $entry->drug,
                            $prescribedDoseMg,
                            $calc['max_calculated_dose_mg'],
                            $weight
                        ),
                    ];
                }
            }

            if (!empty($entry->contraindications)) {
                $alerts[] = [
                    'severity' => 'warning',
                    'code' => 'contraindication',
                    'drug' => $entry->drug,
                    'message' => "Contraindicações ({$entry->drug}): {$entry->contraindications}",
                ];
            }

            if (!empty($entry->species_warnings)) {
                $alerts[] = [
                    'severity' => 'info',
                    'code' => 'species_warning',
                    'drug' => $entry->drug,
                    'message' => "Aviso de espécie ({$entry->drug}): {$entry->species_warnings}",
                ];
            }

            $itemEvaluations[] = [
                'index' => $idx,
                'drug' => $entry->drug,
                'matched_formulary' => true,
                'editorial_status' => $entry->editorial_status ?? 'approved',
                'bibliographic_source' => $entry->bibliographic_source,
                'calculation' => $calc,
            ];
        }

        $interactions = $this->interactionService->check($drugNames)->map(fn ($inter) => [
            'id' => $inter->id,
            'drug_a' => $inter->drug_a,
            'drug_b' => $inter->drug_b,
            'severity' => $inter->severity,
            'description' => $inter->description,
            'mechanism' => $inter->mechanism,
            'management' => $inter->management,
            'source' => $inter->source,
        ])->values()->all();

        return [
            'species' => $normalizedSpecies,
            'weight_kg' => $weight,
            'items' => $itemEvaluations,
            'interactions' => $interactions,
            'alerts' => $alerts,
            'has_critical_alerts' => !empty($interactions) || collect($alerts)->contains(fn ($a) => $a['severity'] === 'danger'),
        ];
    }
}
