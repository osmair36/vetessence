<?php

namespace App\Services\Clinical;

use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\WeightRecord;
use App\Models\User;
use App\Support\SchemaCache as Schema;

class WeightTrackingService
{
    public const ATTENTION_THRESHOLD_PCT = 5.0;
    public const ALERT_THRESHOLD_PCT = 10.0;

    /**
     * Registra uma pesagem calculando automaticamente variação em kg, % e nível de alerta
     * em relação à pesagem imediatamente anterior (sem emitir diagnóstico automático).
     */
    public function recordWeight(array $data, ?User $actor = null): WeightRecord
    {
        $petId = (int) $data['pet_id'];
        $newWeight = round((float) $data['weight'], 2);
        $measurementDate = substr(trim((string) ($data['measurement_date'] ?? today()->toDateString())), 0, 10);

        $previous = WeightRecord::where('pet_id', $petId)
            ->whereDate('measurement_date', '<=', $measurementDate)
            ->orderByDesc('measurement_date')
            ->orderByDesc('id')
            ->first();

        [$variationKg, $variationPct, $alertLevel] = $this->computeVariation($previous?->weight !== null ? (float) $previous->weight : null, $newWeight);

        $payload = [
            'pet_id' => $petId,
            'weight' => $newWeight,
            'bcs' => $data['bcs'] ?? null,
            'measurement_date' => $measurementDate,
            'measured_by' => $data['measured_by'] ?? $actor?->id,
            'notes' => $data['notes'] ?? null,
            'branch_id' => $data['branch_id'] ?? $actor?->branch_id,
        ];

        if (Schema::hasColumn('weight_records', 'context')) {
            $payload['context'] = (string) ($data['context'] ?? 'consulta');
            $payload['medical_record_id'] = $data['medical_record_id'] ?? null;
            $payload['appointment_id'] = $data['appointment_id'] ?? null;
            $payload['variation_kg'] = $variationKg;
            $payload['variation_percent'] = $variationPct;
            $payload['alert_level'] = $alertLevel;
        }

        return WeightRecord::create($payload);
    }

    /**
     * Sincroniza peso informado nos sinais vitais do prontuário (`vital_signs.weight`) com `weight_records`.
     */
    public function syncFromMedicalRecord(MedicalRecord $record, ?User $actor = null): ?WeightRecord
    {
        $rawWeight = $record->vital_signs['weight'] ?? null;
        if ($rawWeight === null || trim((string) $rawWeight) === '') {
            return null;
        }

        $numericStr = str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string) $rawWeight));
        $weight = (float) $numericStr;
        if ($weight <= 0 || $weight > 500) {
            return null;
        }

        if (Schema::hasColumn('weight_records', 'medical_record_id')) {
            $existing = WeightRecord::where('medical_record_id', $record->id)->first();
            if ($existing) {
                $previous = WeightRecord::where('pet_id', $record->pet_id)
                    ->where('id', '!=', $existing->id)
                    ->whereDate('measurement_date', '<=', $record->date?->toDateString() ?? today()->toDateString())
                    ->orderByDesc('measurement_date')
                    ->orderByDesc('id')
                    ->first();

                [$vKg, $vPct, $alert] = $this->computeVariation($previous?->weight !== null ? (float) $previous->weight : null, $weight);
                $existing->update([
                    'weight' => round($weight, 2),
                    'variation_kg' => $vKg,
                    'variation_percent' => $vPct,
                    'alert_level' => $alert,
                ]);

                return $existing->fresh();
            }
        }

        return $this->recordWeight([
            'pet_id' => $record->pet_id,
            'weight' => $weight,
            'measurement_date' => $record->date?->toDateString() ?? today()->toDateString(),
            'context' => 'consulta',
            'medical_record_id' => $record->id,
            'appointment_id' => $record->appointment_id,
            'measured_by' => $record->user_id ?? $actor?->id,
            'notes' => "Sincronizado automaticamente do prontuário #{$record->id}",
            'branch_id' => $record->branch_id ?? $actor?->branch_id,
        ], $actor);
    }

    /**
     * Calcula variação absoluta (kg), percentual (%) e nível de alerta informativo.
     * Nunca emite diagnóstico clínico automático.
     *
     * @return array{0: float|null, 1: float|null, 2: string}
     */
    public function computeVariation(?float $previousWeight, float $currentWeight, float $attentionPct = self::ATTENTION_THRESHOLD_PCT, float $alertPct = self::ALERT_THRESHOLD_PCT): array
    {
        if ($previousWeight === null || $previousWeight <= 0) {
            return [null, null, 'normal'];
        }

        $diffKg = round($currentWeight - $previousWeight, 2);
        $diffPct = round(($diffKg / $previousWeight) * 100, 2);
        $absPct = abs($diffPct);

        $level = 'normal';
        if ($absPct >= $alertPct) {
            $level = 'alert';
        } elseif ($absPct >= $attentionPct) {
            $level = 'attention';
        }

        return [$diffKg, $diffPct, $level];
    }

    /**
     * Retorna resumo evolutivo e série cronológica pronta para o gráfico Chart.js.
     */
    public function getPetWeightSummary(Pet $pet): array
    {
        $records = WeightRecord::with('measuredBy:id,name')
            ->where('pet_id', $pet->id)
            ->orderBy('measurement_date')
            ->orderBy('id')
            ->get();

        $latest = $records->last();
        $previous = $records->count() >= 2 ? $records->get($records->count() - 2) : null;
        [$vKg, $vPct, $alert] = $latest
            ? $this->computeVariation($previous?->weight !== null ? (float) $previous->weight : null, (float) $latest->weight)
            : [null, null, 'normal'];

        $alertMessage = null;
        if ($alert === 'alert' && $vPct !== null) {
            $direction = $vPct < 0 ? 'redução' : 'aumento';
            $alertMessage = sprintf(
                'Atenção clínica: variação ponderal relevante (%s de %.1f%% / %+.2f kg desde a última pesagem). Avalie o histórico clínico do paciente.',
                $direction,
                abs($vPct),
                $vKg
            );
        } elseif ($alert === 'attention' && $vPct !== null) {
            $direction = $vPct < 0 ? 'redução' : 'aumento';
            $alertMessage = sprintf(
                'Monitoramento ponderal: %s de %.1f%% (%+.2f kg) desde a última medição.',
                $direction,
                abs($vPct),
                $vKg
            );
        }

        return [
            'pet_id' => $pet->id,
            'pet_name' => $pet->name,
            'count' => $records->count(),
            'latest_weight' => $latest ? (float) $latest->weight : null,
            'latest_date' => $latest?->measurement_date?->format('d/m/Y'),
            'variation_kg' => $vKg,
            'variation_percent' => $vPct,
            'alert_level' => $alert,
            'alert_message' => $alertMessage,
            'series' => $records->map(fn (WeightRecord $r) => [
                'id' => $r->id,
                'date' => $r->measurement_date?->format('Y-m-d'),
                'label' => $r->measurement_date?->format('d/m/Y'),
                'weight' => (float) $r->weight,
                'bcs' => $r->bcs,
                'context' => $r->contextLabel(),
                'variation_percent' => $r->variation_percent !== null ? (float) $r->variation_percent : null,
                'alert_level' => $r->alert_level ?? 'normal',
                'measured_by' => $r->measuredBy->name ?? '-',
            ])->values()->all(),
        ];
    }
}
