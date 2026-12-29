<?php

namespace App\Services\OnlineOrders;

use App\Models\OnlineAccessToken;
use App\Models\Pet;
use App\Models\Setting;
use App\Models\Tutor;
use Illuminate\Support\Facades\Schema;

class OnlineStoreCtaService
{
    public const SETTING_ENABLED = 'online_orders.append_store_cta_default';
    public const SETTING_BUTTON_TEXT = 'online_orders.store_cta_button_text';
    public const SETTING_FOOTER_TEXT = 'online_orders.store_cta_footer_text';

    public const DEFAULT_BUTTON_TEXT = 'Comprar / Agendar Online';
    public const DEFAULT_FOOTER_TEXT = 'Aproveite para adquirir produtos e agendar serviços pelo WhatsApp';

    /**
     * Por padrão (DEFAULT) permanece DESATIVADO (desmarcado) nas notificações enviadas aos tutores.
     */
    public function isEnabled(): bool
    {
        try {
            $val = Setting::get(self::SETTING_ENABLED, '0');

            return in_array((string) $val, ['1', 'true', 'yes', 'on'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    public function buttonText(): string
    {
        try {
            $text = trim((string) Setting::get(self::SETTING_BUTTON_TEXT, self::DEFAULT_BUTTON_TEXT));

            return $text !== '' ? mb_substr($text, 0, 25) : self::DEFAULT_BUTTON_TEXT;
        } catch (\Throwable) {
            return self::DEFAULT_BUTTON_TEXT;
        }
    }

    public function footerText(): string
    {
        try {
            $text = trim((string) Setting::get(self::SETTING_FOOTER_TEXT, self::DEFAULT_FOOTER_TEXT));

            return $text !== '' ? mb_substr($text, 0, 60) : self::DEFAULT_FOOTER_TEXT;
        } catch (\Throwable) {
            return self::DEFAULT_FOOTER_TEXT;
        }
    }

    public function saveSettings(bool $enabled, ?string $buttonText = null, ?string $footerText = null): void
    {
        Setting::set(self::SETTING_ENABLED, $enabled ? '1' : '0');
        if ($buttonText !== null && trim($buttonText) !== '') {
            Setting::set(self::SETTING_BUTTON_TEXT, mb_substr(trim($buttonText), 0, 25));
        }
        if ($footerText !== null && trim($footerText) !== '') {
            Setting::set(self::SETTING_FOOTER_TEXT, mb_substr(trim($footerText), 0, 60));
        }
    }

    /**
     * Gera (ou reaproveita recente) um token seguro nos mesmos moldes da geração manual.
     *
     * @return array{token:?string, url:string, button_text:string, footer_text:string}
     */
    public function resolveForTutor(
        ?Tutor $tutor,
        ?Pet $pet = null,
        ?int $branchId = null,
        string $source = 'whatsapp_notification',
        int $ttlDays = 7
    ): array {
        $buttonText = $this->buttonText();
        $footerText = $this->footerText();

        if (!$tutor || !Schema::hasTable('online_access_tokens')) {
            return [
                'token' => null,
                'url' => route('online-store.identify'),
                'button_text' => $buttonText,
                'footer_text' => $footerText,
            ];
        }

        // Reaproveita um token ainda válido emitido recentemente para o mesmo tutor/pet/origem (evita spam de tokens em pré-visualizações)
        $existing = OnlineAccessToken::where('tutor_id', $tutor->id)
            ->when($pet, fn ($q) => $q->where('pet_id', $pet->id))
            ->where('source', $source)
            ->where('expires_at', '>', now()->addDays(2))
            ->latest('id')
            ->first();

        $accessToken = $existing ?: OnlineAccessToken::generateForTutor(
            $tutor,
            $pet,
            $branchId,
            $source,
            $ttlDays
        );

        return [
            'token' => $accessToken->token,
            'url' => route('online-store.show', ['token' => $accessToken->token]),
            'button_text' => $buttonText,
            'footer_text' => $footerText,
        ];
    }

    /**
     * Anexa o bloco visual em destaque da Loja Online ao texto da mensagem (sem duplicar caso já contenha /loja/).
     */
    public function appendCtaBlock(string $message, string $storeUrl, ?string $buttonText = null): string
    {
        $trimmed = trim($message);
        if ($storeUrl === '' || str_contains($trimmed, '/loja/')) {
            return $trimmed;
        }

        $label = $buttonText ?: $this->buttonText();

        return $trimmed
            . "\n\n━━━━━━━━━━━━━━━━━━\n"
            . "🛒 *{$label}*\n"
            . "Compre produtos e agende serviços direto pelo WhatsApp:\n"
            . "👉 {$storeUrl}";
    }

    /**
     * Retorna a URL base de loja usada nos botões URL dinâmicos de templates da Meta.
     */
    public function metaTemplateButtonBaseUrl(): string
    {
        $base = rtrim((string) config('app.url', 'https://amigobicho.com.br'), '/');
        if (!str_starts_with($base, 'http://') && !str_starts_with($base, 'https://')) {
            $base = 'https://' . $base;
        }

        return $base . '/loja/';
    }
}
