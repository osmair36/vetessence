<?php

namespace App\Services\Notification\WhatsApp;

use App\Services\Notification\Contracts\WhatsAppProvider;
use App\Services\Notification\NotificationResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class MyZapProvider implements WhatsAppProvider
{
    private const ULTIMO_ENVIO = 'myzap:ultimo_envio';

    public function __construct(
        protected MyZapClient $client,
    ) {}

    public function getName(): string
    {
        return 'MyZap';
    }

    public function send(string $from, string $to, string $message, ?string $mediaUrl = null): NotificationResult
    {
        $phone = WhatsAppPhoneNormalizer::normalize($to);
        if ($phone === null) {
            return NotificationResult::failed($this->getName(), 'MyZap: número de telefone inválido.');
        }

        try {
            $this->respeitarIntervalo();

            $resposta = $mediaUrl
                ? $this->client->enviarArquivo($phone, $mediaUrl, $message)
                : $this->client->enviarTexto($phone, $message);

            $id = $resposta['messageId'] ?? null;
            Log::info('MyZap WhatsApp sent', [
                'to_suffix' => substr($phone, -4),
                'has_media' => $mediaUrl !== null,
                'messageId' => is_string($id) ? $id : null,
            ]);

            return NotificationResult::success($this->getName(), is_string($id) ? $id : null);
        } catch (\Throwable $e) {
            Log::warning('MyZap WhatsApp failed', [
                'to_suffix' => substr($phone, -4),
                'error' => $e->getMessage(),
            ]);

            return NotificationResult::failed($this->getName(), $e->getMessage());
        } finally {
            Cache::put(self::ULTIMO_ENVIO, microtime(true), 60);
        }
    }

    /** Aplica intervalo configuravel em envios em lote/console para evitar bloqueio por disparo rapido. */
    private function respeitarIntervalo(): void
    {
        if (! app()->runningInConsole()) {
            return;
        }

        $intervalo = max(0, (int) config('myzap.intervalo', 5));
        if ($intervalo === 0) {
            return;
        }

        $espera = (float) Cache::get(self::ULTIMO_ENVIO, 0) + $intervalo - microtime(true);
        if ($espera > 0) {
            Sleep::for((int) ceil($espera))->seconds();
        }
    }
}
