<?php

namespace App\Services\Notification\WhatsApp;

/**
 * Normalizador centralizado de telefones para o padrão exigido pela Meta WhatsApp Cloud API:
 * somente dígitos, sem parênteses, sem espaços, sem hífens, sem "+" e com DDI obrigatório (ex.: 5544999999999).
 */
class WhatsAppPhoneNormalizer
{
    /**
     * DDIs internacionais comuns na fronteira/Mercosul aceitos mesmo sem "+".
     */
    private const KNOWN_INTL_DDIS = ['595', '598', '591', '54', '56', '57', '51', '351'];

    public static function normalize(?string $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '') {
            return null;
        }

        $hasExplicitPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed);

        if (!$digits) {
            return null;
        }

        // Remove prefixo internacional "00" (ex.: 005544999999999 ou 00595...)
        if (str_starts_with($digits, '00') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
            $hasExplicitPlus = true;
        }

        // Remove zero à esquerda do DDD (ex.: (044) 99999-9999 -> 44999999999)
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return null;
        }

        $len = strlen($digits);

        // Número brasileiro com DDI 55 já presente (12 = 55+DDD+8 ou 13 = 55+DDD+9)
        if (($len === 12 || $len === 13) && str_starts_with($digits, '55')) {
            return $digits;
        }

        // Número brasileiro sem DDI (10 = DDD+8 ou 11 = DDD+9, com ou sem parênteses)
        if ($len === 10 || $len === 11) {
            // Se começou com "+" explícito e DDI estrangeiro conhecido (ex.: +595...)
            if ($hasExplicitPlus && !str_starts_with($digits, '55')) {
                return $digits;
            }

            return '55' . $digits;
        }

        // Número internacional com "+" explícito (padrão E.164: 10 a 15 dígitos)
        if ($hasExplicitPlus && $len >= 10 && $len <= 15) {
            return $digits;
        }

        // Número internacional de fronteira sem "+" (ex.: (595) 999332379 -> 595999332379)
        if ($len >= 11 && $len <= 15) {
            foreach (self::KNOWN_INTL_DDIS as $ddi) {
                if (str_starts_with($digits, $ddi)) {
                    return $digits;
                }
            }
        }

        return null;
    }

    public static function normalizeFirst(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            $normalized = self::normalize(is_string($candidate) ? $candidate : null);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    public static function isValid(?string $raw): bool
    {
        return self::normalize($raw) !== null;
    }
}
