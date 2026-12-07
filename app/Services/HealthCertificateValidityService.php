<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class HealthCertificateValidityService
{
    public const DEFAULT_DAYS = 10;

    /**
     * Prazos rápidos sugeridos (em dias corridos a partir da emissão):
     * - 10 dias: padrão nacional (companhias aéreas) e atestado clínico para CVI
     * - 30 dias: viagens rodoviárias, hospedagens, eventos e exigências específicas
     * - 60 dias: CVI para países do Mercosul (Resolução GMC / MAPA)
     */
    public const PRESET_DAYS = [10, 30, 60];

    public const MERCOSUL_KEYWORDS = [
        'argentina',
        'uruguai',
        'uruguay',
        'paraguai',
        'paraguay',
        'mercosul',
        'mercosur',
    ];

    public function calculateExpirationDate(CarbonInterface|string $issueDate, int $days = self::DEFAULT_DAYS): Carbon
    {
        $base = $issueDate instanceof CarbonInterface
            ? Carbon::instance($issueDate)
            : Carbon::parse($issueDate);

        return $base->copy()->startOfDay()->addDays(max(0, $days));
    }

    public function normalizePresetDays(mixed $days): ?int
    {
        if ($days === null || $days === '') {
            return null;
        }

        $parsed = (int) $days;

        return in_array($parsed, self::PRESET_DAYS, true) ? $parsed : null;
    }

    /**
     * Resolve a data de validade aplicando precedência absoluta para edição manual:
     * 1. Qualquer data explicitamente informada em $submittedExpirationDate sempre prevalece.
     * 2. Se o campo foi limpo manualmente ($isManual = true e vazio), retorna null (Indeterminada).
     * 3. Em novo certificado ($isCreate = true), quando vazio e não manual, aplica o prazo selecionado (padrão 10 dias).
     * 4. Em edição ($isCreate = false), só recalcula se vazio, não manual e com um preset válido selecionado.
     */
    public function resolveExpirationDate(
        CarbonInterface|string $issueDate,
        ?string $submittedExpirationDate,
        bool $isManual = false,
        mixed $presetDays = null,
        bool $isCreate = true
    ): ?string {
        $trimmed = trim((string) ($submittedExpirationDate ?? ''));

        if ($trimmed !== '') {
            return Carbon::parse($trimmed)->toDateString();
        }

        if ($isManual) {
            return null;
        }

        $normalizedPreset = $this->normalizePresetDays($presetDays);

        if ($isCreate) {
            $days = $normalizedPreset ?? self::DEFAULT_DAYS;

            return $this->calculateExpirationDate($issueDate, $days)->toDateString();
        }

        if ($normalizedPreset !== null) {
            return $this->calculateExpirationDate($issueDate, $normalizedPreset)->toDateString();
        }

        return null;
    }

    public function diffDays(CarbonInterface|string|null $issueDate, CarbonInterface|string|null $expirationDate): ?int
    {
        if (!$issueDate || !$expirationDate) {
            return null;
        }

        $start = $issueDate instanceof CarbonInterface
            ? Carbon::instance($issueDate)->startOfDay()
            : Carbon::parse($issueDate)->startOfDay();

        $end = $expirationDate instanceof CarbonInterface
            ? Carbon::instance($expirationDate)->startOfDay()
            : Carbon::parse($expirationDate)->startOfDay();

        return (int) $start->diffInDays($end, false);
    }

    public function isMercosulDestination(?string $destination): bool
    {
        $normalized = mb_strtolower(trim((string) ($destination ?? '')));

        if ($normalized === '') {
            return false;
        }

        foreach (self::MERCOSUL_KEYWORDS as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }
}
