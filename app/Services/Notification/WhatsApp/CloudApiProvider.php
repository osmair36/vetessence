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
            'text' => ['body' => $message],
        ];

        return $this->dispatchPayload($normalizedPhone, $payload, 'text');
    }

    /**
     * Envia mensagem usando Modelo Oficial (Template) aprovado na Meta WhatsApp Cloud API.
     * Obrigatório pela Meta para conversas iniciadas pela clínica fora da janela de 24 horas.
     *
     * @param  array<int, string>  $bodyParameters
     */
    public function sendTemplate(
        string $to,
        string $templateName,
        ?string $languageCode = null,
        array $bodyParameters = []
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

            $templateBlock['components'] = [
                [
                    'type' => 'body',
                    'parameters' => $parameters,
                ],
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $normalizedPhone,
            'type' => 'template',
            'template' => $templateBlock,
        ];

        return $this->dispatchPayload($normalizedPhone, $payload, "template:{$cleanName}");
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
