<?php

namespace App\Services\Notification\WhatsApp;

use App\Services\Notification\Contracts\WhatsAppProvider;
use App\Services\Notification\NotificationResult;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CloudApiProvider implements WhatsAppProvider
{
    public const GRAPH_VERSION = 'v21.0';

    public function __construct(
        protected array $config,
    ) {}

    public function getName(): string
    {
        return 'WhatsApp Cloud API';
    }

    public function usesTemplates(): bool
    {
        return ($this->config['use_templates'] ?? '0') === '1'
            || ($this->config['use_templates'] ?? false) === true;
    }

    public function getDefaultLanguage(): string
    {
        $lang = trim((string) ($this->config['template_language'] ?? 'pt_BR'));

        return $lang !== '' ? $lang : 'pt_BR';
    }

    public function send(string $from, string $to, string $message, ?string $mediaUrl = null): NotificationResult
    {
        $normalizedPhone = WhatsAppPhoneNormalizer::normalize($to);
        if (!$normalizedPhone) {
            return NotificationResult::failed(
                $this->getName(),
                'Número de telefone inválido para WhatsApp Cloud API (informe DDD + número).'
            );
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $normalizedPhone,
            'type' => 'text',
            'text' => [
                'preview_url' => str_contains($message, 'http://') || str_contains($message, 'https://'),
                'body' => $message,
            ],
        ];

        return $this->dispatchPayload($normalizedPhone, $payload, 'text');
    }

    /**
     * Envia mensagem interativa com botão clicável em destaque (CTA URL) na Meta WhatsApp Cloud API.
     * Caso a Meta rejeite o formato interativo, faz fallback automático para texto com preview_url.
     */
    public function sendInteractiveCtaUrl(
        string $to,
        string $bodyText,
        string $buttonText,
        string $url,
        ?string $footerText = null
    ): NotificationResult {
        $normalizedPhone = WhatsAppPhoneNormalizer::normalize($to);
        if (!$normalizedPhone) {
            return NotificationResult::failed(
                $this->getName(),
                'Número de telefone inválido para WhatsApp Cloud API (informe DDD + número).'
            );
        }

        $cleanBody = trim($bodyText);
        // Remove bloco duplicado de URL no corpo quando o botão interativo já carrega o link
        $cleanBody = preg_replace('/\n*━+\n🛒[^\n]*\n[^\n]*\n👉\s*https?:\/\/\S+\s*$/u', '', $cleanBody) ?? $cleanBody;
        $cleanBody = mb_substr(trim($cleanBody), 0, 1024);

        $interactive = [
            'type' => 'cta_url',
            'body' => ['text' => $cleanBody !== '' ? $cleanBody : 'Confira nossa loja online!'],
            'action' => [
                'name' => 'cta_url',
                'parameters' => [
                    'display_text' => mb_substr(trim($buttonText) ?: 'Comprar / Agendar Online', 0, 20),
                    'url' => $url,
                ],
            ],
        ];

        if ($footerText !== null && trim($footerText) !== '') {
            $interactive['footer'] = ['text' => mb_substr(trim($footerText), 0, 60)];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $normalizedPhone,
            'type' => 'interactive',
            'interactive' => $interactive,
        ];

        $result = $this->dispatchPayload($normalizedPhone, $payload, 'interactive:cta_url');
        if ($result->success) {
            return $result;
        }

        // Fallback seguro para texto com link em destaque caso a conta/janela rejeite cta_url
        $fallbackBody = str_contains($bodyText, $url)
            ? $bodyText
            : trim($bodyText) . "\n\n🛒 *{$buttonText}*\n👉 {$url}";

        return $this->send('', $to, $fallbackBody);
    }

    /**
     * Envia mensagem usando Modelo Oficial (Template) aprovado na Meta WhatsApp Cloud API.
     * Obrigatório pela Meta para conversas iniciadas pela clínica fora da janela de 24 horas.
     * Suporta botão URL dinâmico em destaque (index 0) com fallback seguro se o template ainda não possuir botão.
     *
     * @param  array<int, string>  $bodyParameters
     */
    public function sendTemplate(
        string $to,
        string $templateName,
        ?string $languageCode = null,
        array $bodyParameters = [],
        ?string $buttonUrlSuffix = null
    ): NotificationResult {
        $normalizedPhone = WhatsAppPhoneNormalizer::normalize($to);
        if (!$normalizedPhone) {
            return NotificationResult::failed(
                $this->getName(),
                'Número de telefone inválido para WhatsApp Cloud API (informe DDD + número).'
            );
        }

        $cleanName = trim($templateName);
        if ($cleanName === '') {
            return NotificationResult::failed(
                $this->getName(),
                'Nome do modelo (template) da Meta não informado.'
            );
        }

        $templateBlock = [
            'name' => $cleanName,
            'language' => [
                'code' => trim((string) ($languageCode ?: $this->getDefaultLanguage())),
            ],
        ];

        $components = [];
        if (!empty($bodyParameters)) {
            $parameters = [];
            foreach ($bodyParameters as $param) {
                $cleanParam = str_replace(["\r\n", "\r", "\n", "\t"], ' ', (string) $param);
                $cleanParam = preg_replace('/[ ]{2,}/', ' ', $cleanParam) ?? $cleanParam;
                $cleanParam = trim($cleanParam);
                $parameters[] = [
                    'type' => 'text',
                    'text' => $cleanParam !== '' ? $cleanParam : '-',
                ];
            }

            $components[] = [
                'type' => 'body',
                'parameters' => $parameters,
            ];
        }

        $hasButtonComponent = false;
        if ($buttonUrlSuffix !== null && trim($buttonUrlSuffix) !== '') {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => trim($buttonUrlSuffix),
                    ],
                ],
            ];
            $hasButtonComponent = true;
        }

        if (!empty($components)) {
            $templateBlock['components'] = $components;
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $normalizedPhone,
            'type' => 'template',
            'template' => $templateBlock,
        ];

        $result = $this->dispatchPayload($normalizedPhone, $payload, "template:{$cleanName}");

        // Se o template aprovado na Meta ainda não foi atualizado com o botão URL dinâmico, tenta reenviar sem o botão
        if (!$result->success && $hasButtonComponent && $this->isButtonMismatchError((string) $result->error)) {
            $componentsWithoutButton = array_values(array_filter(
                $components,
                fn (array $c) => ($c['type'] ?? '') !== 'button'
            ));
            if (empty($componentsWithoutButton)) {
                unset($payload['template']['components']);
            } else {
                $payload['template']['components'] = $componentsWithoutButton;
            }

            return $this->dispatchPayload($normalizedPhone, $payload, "template:{$cleanName}:no-btn-fallback");
        }

        return $result;
    }

    /**
     * Envia código OTP usando template de autenticação (AUTHENTICATION) aprovado na Meta Cloud API.
     * Suporta templates com botão COPY_CODE (sub_type=url, index=0) com fallback automático para corpo simples.
     * Nunca registra o código OTP em logs.
     */
    public function sendAuthenticationOtpTemplate(
        string $to,
        string $templateName,
        string $code,
        ?string $languageCode = null
    ): NotificationResult {
        return $this->sendTemplate(
            $to,
            $templateName,
            $languageCode ?: $this->getDefaultLanguage(),
            [$code],
            $code
        );
    }

    protected function isButtonMismatchError(string $error): bool
    {
        $lower = mb_strtolower($error);

        return str_contains($lower, '#132000')
            || str_contains($lower, '#132018')
            || str_contains($lower, 'button')
            || str_contains($lower, 'number of localizable_params');
    }

    protected function dispatchPayload(string $normalizedPhone, array $payload, string $mode): NotificationResult
    {
        try {
            $accessToken = trim((string) ($this->config['access_token'] ?? ''));
            $phoneNumberId = trim((string) ($this->config['phone_number_id'] ?? ''));

            if ($accessToken === '' || $phoneNumberId === '') {
                return NotificationResult::failed(
                    $this->getName(),
                    'Credenciais da WhatsApp Cloud API incompletas (informe Access Token e Phone Number ID).'
                );
            }

            $response = Http::withToken($accessToken)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->timeout(20)
                ->post("https://graph.facebook.com/" . self::GRAPH_VERSION . "/{$phoneNumberId}/messages", $payload);

            if ($response->successful()) {
                $messageId = $response->json('messages.0.id');
                Log::info('Cloud API WhatsApp sent', [
                    'to' => $normalizedPhone,
                    'mode' => $mode,
                    'messageId' => $messageId,
                ]);

                return NotificationResult::success($this->getName(), $messageId);
            }

            $detailedError = $this->formatMetaError($response);
            Log::warning('Cloud API WhatsApp error', [
                'to' => $normalizedPhone,
                'mode' => $mode,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return NotificationResult::failed($this->getName(), $detailedError);
        } catch (\Throwable $e) {
            Log::error('Cloud API WhatsApp failed', [
                'to' => $normalizedPhone,
                'mode' => $mode,
                'error' => $e->getMessage(),
            ]);

            return NotificationResult::failed($this->getName(), $e->getMessage());
        }
    }

    protected function formatMetaError(Response $response): string
    {
        $error = $response->json('error');
        if (is_array($error)) {
            $code = $error['code'] ?? null;
            $msg = (string) ($error['error_user_msg'] ?? $error['message'] ?? '');
            if ($code !== null && $msg !== '') {
                return "Cloud API error {$response->status()} (#{$code}): {$msg}";
            }
            if ($msg !== '') {
                return "Cloud API error {$response->status()}: {$msg}";
            }
        }

        return "Cloud API error: {$response->status()}";
    }
}
