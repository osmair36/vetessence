<?php

namespace App\Services\Notification\WhatsApp;

use App\Models\Setting;
use App\Services\OnlineOrders\OnlineStoreCtaService;

class WhatsAppFooterService
{
    public const DEFAULT_CLINIC_NAME = 'Amigo Bicho — Clínica Veterinária & Pet Shop';
    public const DEFAULT_ADDRESS = 'Rua Rio de Janeiro, 178 - Jardim América';
    public const DEFAULT_CITY = 'Assis Chateaubriand';
    public const DEFAULT_STATE = 'PR';
    public const DEFAULT_EMAIL = 'amigobicho665@gmail.com';
    public const DEFAULT_WHATSAPP = '(44) 9833-0660';

    public const FOOTER_DIVIDER = '──────────────────────────';

    /**
     * Retorna os dados institucionais oficiais da clínica com defaults pré-cadastrados.
     *
     * @return array{name:string, address:string, email:string, whatsapp:string, logo_url:string}
     */
    public function clinicDetails(): array
    {
        $name = self::DEFAULT_CLINIC_NAME;
        $address = self::DEFAULT_ADDRESS;
        $city = self::DEFAULT_CITY;
        $state = self::DEFAULT_STATE;
        $email = self::DEFAULT_EMAIL;
        $whatsapp = self::DEFAULT_WHATSAPP;

        try {
            $configuredName = function_exists('branding') ? trim((string) branding('clinic_name', '')) : '';
            if ($configuredName !== '') {
                $name = $configuredName;
            }

            $cfgAddress = trim((string) Setting::get('clinic.address', ''));
            if ($cfgAddress !== '') {
                $address = $cfgAddress;
            }

            $cfgCity = trim((string) Setting::get('clinic.city', ''));
            if ($cfgCity !== '') {
                $city = $cfgCity;
            }

            $cfgState = trim((string) Setting::get('clinic.state', ''));
            if ($cfgState !== '') {
                $state = $cfgState;
            }

            $cfgEmail = trim((string) Setting::get('clinic.email', ''));
            if ($cfgEmail !== '' && $cfgEmail !== 'contato@amigobicho.com.br') {
                $email = $cfgEmail;
            }

            $cfgWhatsapp = trim((string) Setting::get('clinic.whatsapp', ''));
            $cfgPhone = trim((string) Setting::get('clinic.phone', ''));
            if ($cfgWhatsapp !== '' && $cfgWhatsapp !== '(44) 99833-0660') {
                $whatsapp = $cfgWhatsapp;
            } elseif ($cfgPhone !== '') {
                $whatsapp = $cfgPhone;
            }
        } catch (\Throwable) {
            // Mantém defaults seguros
        }

        $fullAddress = trim($address);
        $cityState = trim($city . ($state !== '' ? " - {$state}" : ''));
        if ($cityState !== '' && !str_contains(mb_strtolower($fullAddress), mb_strtolower($city))) {
            $fullAddress = $fullAddress !== '' ? "{$fullAddress} • {$cityState}" : $cityState;
        }

        $logoRel = file_exists(public_path('img/logo-amigo-bicho-3d.png'))
            ? 'img/logo-amigo-bicho-3d.png'
            : 'img/logo-amigobicho.png';

        return [
            'name' => $name,
            'address' => $fullAddress,
            'email' => $email,
            'whatsapp' => $whatsapp,
            'logo_url' => asset($logoRel),
        ];
    }

    /**
     * Monta o rodapé padrão profissional para mensagens e notificações via WhatsApp.
     */
    public function buildFooter(): string
    {
        $info = $this->clinicDetails();

        $lines = [
            self::FOOTER_DIVIDER,
            "🐾 *{$info['name']}*",
        ];

        if ($info['address'] !== '') {
            $lines[] = "📍 {$info['address']}";
        }
        if ($info['whatsapp'] !== '') {
            $lines[] = "📱 WhatsApp: {$info['whatsapp']}";
        }
        if ($info['email'] !== '') {
            $lines[] = "✉️ E-mail: {$info['email']}";
        }

        return implode("\n", $lines);
    }

    /**
     * Remove blocos antigos de CTA/links da Loja Online do corpo da mensagem.
     */
    public function stripLegacyOnlineStoreBlocks(string $message): string
    {
        // Remove bloco padronizado "━━━━━━━━━━━━━━━━━━\n🛒 *Comprar / Agendar Online*..."
        $cleaned = preg_replace(
            '/\R{0,2}[━─\-_=]{6,}\R*🛒[^\r\n]*(?:\R[^\r\n]*){0,3}(?:\/loja\/[^\s]*)?/u',
            '',
            $message
        ) ?? $message;

        // Remove linhas isoladas contendo {LINK_PEDIDO_ONLINE} ou URL direta de /loja/<token>
        $cleaned = preg_replace(
            '/^\s*(?:👉\s*)?(?:.*\{LINK_PEDIDO_ONLINE\}.*|.*https?:\/\/[^\s]+\/loja\/[^\s]+.*)\s*$/imu',
            '',
            $cleaned
        ) ?? $cleaned;

        // Remove excesso de quebras de linha consecutivas
        $cleaned = preg_replace('/\R{3,}/', "\n\n", $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    /**
     * Aplica o rodapé institucional padrão de forma idempotente (nunca duplica).
     */
    public function appendFooter(string $message, bool $preserveStoreCta = false): string
    {
        $ctaEnabled = $preserveStoreCta && app(OnlineStoreCtaService::class)->isEnabled();
        $body = $ctaEnabled ? trim($message) : $this->stripLegacyOnlineStoreBlocks($message);

        if ($body === '') {
            return $this->buildFooter();
        }

        // Evita duplicação caso o rodapé institucional já esteja anexado
        if (str_contains($body, self::FOOTER_DIVIDER) && str_contains($body, '✉️ E-mail:')) {
            return $body;
        }

        return $body . "\n\n" . $this->buildFooter();
    }
}
