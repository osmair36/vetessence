<?php

namespace App\Services\Payment\Providers;

use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\Payment\Contracts\DynamicPixProvider;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelHigh;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Provider plugável de PIX Dinâmico para PSP externo (Efí, Sicredi, Sicoob, Cora, Asaas, Banco do Brasil, etc.).
 *
 * Configurações esperadas em $gateway->config:
 * - psp_name: Nome identificador do PSP (ex.: "Sicredi PIX", "Efí", "Asaas")
 * - api_base_url: URL base da API do PSP (ex.: "https://api.psp.com.br/v1")
 * - charge_endpoint: caminho relativo p/ criação (padrão "/pix/charges")
 * - query_endpoint: caminho relativo p/ consulta (padrão "/pix/charges/{id}")
 * - refund_endpoint: caminho relativo p/ estorno (padrão "/pix/charges/{id}/refund")
 * - auth_type: "bearer" | "api_key" | "basic" (padrão "bearer")
 * - api_key / client_id / client_secret / pix_key
 * - webhook_enabled: bool (padrão true; defina false para desabilitar webhooks caso o PSP não suporte HMAC+timestamp)
 * - signature_header: nome do header HMAC-SHA256 no webhook (padrão "X-Webhook-Signature")
 * - timestamp_header: nome do header de timestamp Unix obrigatório (padrão "X-Webhook-Timestamp")
 * - event_id_header: nome do header opcional de ID único do evento (padrão "X-Webhook-Event-Id")
 * - signature_scheme: "timestamp_dot_body" (padrão: "{ts}.{rawBody}") | "timestamp_colon_body" | "body_dot_timestamp" | "disabled"
 * - replay_window_seconds: janela máxima em segundos p/ anti-replay (padrão 300, faixa 30..900)
 *
 * LIMITAÇÃO DOCUMENTADA: caso o PSP escolhido em produção utilize apenas mTLS (padrão Bacen sem HMAC+timestamp),
 * mantenha `webhook_enabled = false` / `signature_scheme = 'disabled'` até implementar um adapter dedicado para o PSP.
 * Nunca gera cobrança fictícia nem aprova pagamento sem confirmação autenticada pelo PSP.
 */
class GenericPixPspProvider implements DynamicPixProvider
{
    public function __construct(
        protected PaymentGateway $gateway,
    ) {}

    public function supportsAutomaticConfirmation(): bool
    {
        return true;
    }

    public function charge(Invoice $invoice): array
    {
        return $this->createDynamicPixCharge($invoice, 30);
    }

    public function checkout(Invoice $invoice): array
    {
        return $this->createDynamicPixCharge($invoice, 30);
    }

    public function createDynamicPixCharge(Invoice $invoice, int $expiresInMinutes = 30, array $payer = []): array
    {
        $config = $this->gateway->config ?? [];
        $baseUrl = rtrim((string) ($config['api_base_url'] ?? ''), '/');
        $credential = trim((string) ($this->gateway->secret_key ?: ($config['api_key'] ?? $config['client_secret'] ?? '')));

        if ($baseUrl === '' || $credential === '') {
            return [
                'success' => false,
                'transaction_id' => null,
                'txid' => null,
                'status' => 'unconfigured',
                'qr_code' => null,
                'qr_code_base64' => null,
                'expires_at' => null,
                'redirect_url' => null,
                'message' => 'PSP PIX Dinâmico cadastrado, mas sem URL de API ou credenciais configuradas. Complete as credenciais do PSP em Financeiro > Gateways de Pagamento.',
                'raw_response' => [],
            ];
        }

        $endpoint = '/' . ltrim((string) ($config['charge_endpoint'] ?? '/pix/charges'), '/');
        $expiresAt = now()->addMinutes(max(1, $expiresInMinutes));
        $txid = 'AB' . preg_replace('/[^A-Za-z0-9]/', '', (string) $invoice->invoice_number) . substr(md5((string) $invoice->id . '|' . now()->timestamp), 0, 8);
        $txid = substr($txid, 0, 35);

        $payload = [
            'txid' => $txid,
            'reference' => (string) $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'amount' => round((float) $invoice->total, 2),
            'expires_in' => max(60, $expiresInMinutes * 60),
            'expires_at' => $expiresAt->toIso8601String(),
            'pix_key' => $config['pix_key'] ?? null,
            'description' => "Pedido {$invoice->invoice_number}",
            'payer' => array_filter([
                'name' => $payer['name'] ?? $invoice->tutor?->name,
                'document' => preg_replace('/\D+/', '', (string) ($payer['cpf'] ?? $invoice->tutor?->cpf ?? '')),
                'phone' => $payer['phone'] ?? $invoice->tutor?->phone,
            ]),
            'webhook_url' => route('api.payments.webhook', ['gateway' => $this->gateway->id]),
        ];

        try {
            $response = $this->httpClient($config, $credential)
                ->withHeaders(['X-Idempotency-Key' => "inv-{$invoice->id}-{$txid}"])
                ->post($baseUrl . $endpoint, $payload);

            if (!$response->successful()) {
                Log::warning('GenericPixPspProvider: falha ao criar cobrança PIX', [
                    'gateway_id' => $this->gateway->id,
                    'invoice_id' => $invoice->id,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return [
                    'success' => false,
                    'transaction_id' => null,
                    'txid' => null,
                    'status' => 'failed',
                    'qr_code' => null,
                    'qr_code_base64' => null,
                    'expires_at' => null,
                    'redirect_url' => null,
                    'message' => 'PSP PIX retornou erro HTTP ' . $response->status() . ': ' . ($response->json('message') ?? 'Falha ao gerar cobrança PIX.'),
                    'raw_response' => is_array($response->json()) ? $response->json() : ['body' => $response->body()],
                ];
            }

            $body = is_array($response->json()) ? $response->json() : [];
            $transactionId = (string) ($body['transaction_id'] ?? $body['id'] ?? $body['txid'] ?? $txid);
            $returnedTxid = (string) ($body['txid'] ?? $txid);
            $qrCode = $body['qr_code'] ?? $body['pix_copy_paste'] ?? $body['brcode'] ?? $body['emv'] ?? null;
            $qrBase64 = $body['qr_code_base64'] ?? $body['qrcode_base64'] ?? null;

            if (!$qrBase64 && is_string($qrCode) && trim($qrCode) !== '') {
                $qrBase64 = $this->renderQrBase64($qrCode);
            }

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'txid' => $returnedTxid,
                'status' => 'pending',
                'qr_code' => is_string($qrCode) ? $qrCode : null,
                'qr_code_base64' => is_string($qrBase64) ? $qrBase64 : null,
                'expires_at' => (string) ($body['expires_at'] ?? $expiresAt->toIso8601String()),
                'redirect_url' => null,
                'message' => 'Cobrança PIX dinâmica gerada com sucesso.',
                'raw_response' => $body,
            ];
        } catch (\Throwable $e) {
            Log::error('GenericPixPspProvider: exceção ao criar cobrança PIX', [
                'gateway_id' => $this->gateway->id,
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'transaction_id' => null,
                'txid' => null,
                'status' => 'error',
                'qr_code' => null,
                'qr_code_base64' => null,
                'expires_at' => null,
                'redirect_url' => null,
                'message' => 'Erro de comunicação com o PSP PIX: ' . $e->getMessage(),
                'raw_response' => [],
            ];
        }
    }

    public function queryTransaction(string $identifier): array
    {
        return $this->queryDynamicPixCharge($identifier);
    }

    public function queryDynamicPixCharge(string $transactionId): array
    {
        $config = $this->gateway->config ?? [];
        $baseUrl = rtrim((string) ($config['api_base_url'] ?? ''), '/');
        $credential = trim((string) ($this->gateway->secret_key ?: ($config['api_key'] ?? $config['client_secret'] ?? '')));

        if ($baseUrl === '' || $credential === '') {
            return [
                'success' => false,
                'status' => 'unconfigured',
                'transaction_id' => $transactionId,
                'paid_at' => null,
                'amount' => null,
                'end_to_end_id' => null,
                'message' => 'PSP PIX não configurado para consulta.',
                'raw_response' => [],
            ];
        }

        $template = '/' . ltrim((string) ($config['query_endpoint'] ?? '/pix/charges/{id}'), '/');
        $url = $baseUrl . str_replace('{id}', urlencode($transactionId), $template);

        try {
            $response = $this->httpClient($config, $credential)->get($url);
            $body = is_array($response->json()) ? $response->json() : [];

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'status' => 'error',
                    'transaction_id' => $transactionId,
                    'paid_at' => null,
                    'amount' => null,
                    'end_to_end_id' => null,
                    'message' => 'Falha ao consultar cobrança PIX (HTTP ' . $response->status() . ').',
                    'raw_response' => $body,
                ];
            }

            $status = $this->normalizeStatus((string) ($body['status'] ?? 'pending'));

            return [
                'success' => true,
                'status' => $status,
                'transaction_id' => (string) ($body['transaction_id'] ?? $body['id'] ?? $transactionId),
                'paid_at' => $body['paid_at'] ?? null,
                'amount' => isset($body['amount']) ? (float) $body['amount'] : null,
                'end_to_end_id' => $body['end_to_end_id'] ?? $body['endToEndId'] ?? null,
                'message' => $status === 'paid' ? 'PIX confirmado pelo PSP.' : 'Status consultado no PSP.',
                'raw_response' => $body,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 'error',
                'transaction_id' => $transactionId,
                'paid_at' => null,
                'amount' => null,
                'end_to_end_id' => null,
                'message' => 'Erro ao consultar PSP PIX: ' . $e->getMessage(),
                'raw_response' => [],
            ];
        }
    }

    public function verifyWebhook(array $payload, PaymentGateway $gateway): ?array
    {
        // Sem Request/assinatura HMAC, rejeita por segurança (use verifyDynamicPixWebhook)
        Log::warning('GenericPixPspProvider: verifyWebhook chamado sem assinatura HTTP — rejeitado.', [
            'gateway_id' => $gateway->id,
        ]);

        return null;
    }

    public function verifyDynamicPixWebhook(Request $request, PaymentGateway $gateway): ?array
    {
        $config = $gateway->config ?? [];

        // Permite desabilitar webhooks explicitamente (ex.: PSP sem autenticação HMAC+timestamp, como mTLS-only)
        $webhookEnabled = $config['webhook_enabled'] ?? true;
        if ($webhookEnabled === false || $webhookEnabled === 0 || $webhookEnabled === '0' || $webhookEnabled === 'false') {
            Log::warning('GenericPixPspProvider: webhook desabilitado na configuração do gateway.', [
                'gateway_id' => $gateway->id,
            ]);

            return null;
        }

        $secret = trim((string) ($gateway->webhook_secret ?? ''));
        if ($secret === '') {
            Log::warning('GenericPixPspProvider: webhook rejeitado porque webhook_secret não está configurado.', [
                'gateway_id' => $gateway->id,
            ]);

            return null;
        }

        // Esquema explícito vinculando timestamp + corpo bruto no HMAC (fail-closed para esquemas não suportados)
        $scheme = strtolower(trim((string) ($config['signature_scheme'] ?? 'timestamp_dot_body')));
        $supportedSchemes = ['timestamp_dot_body', 'timestamp_colon_body', 'body_dot_timestamp'];
        if (!in_array($scheme, $supportedSchemes, true)) {
            Log::warning('GenericPixPspProvider: webhook rejeitado por signature_scheme desabilitado ou não suportado.', [
                'gateway_id' => $gateway->id,
                'signature_scheme' => $scheme,
            ]);

            return null;
        }

        $headerName = (string) ($config['signature_header'] ?? 'X-Webhook-Signature');
        $providedSig = trim((string) $request->header($headerName, ''));

        if ($providedSig === '') {
            Log::warning('GenericPixPspProvider: webhook rejeitado por ausência de assinatura.', [
                'gateway_id' => $gateway->id,
                'expected_header' => $headerName,
            ]);

            return null;
        }

        // Timestamp obrigatório e validado dentro da janela anti-replay configurável (padrão: 300s)
        $timestampHeader = (string) ($config['timestamp_header'] ?? 'X-Webhook-Timestamp');
        $providedTs = trim((string) $request->header($timestampHeader, ''));
        $replayWindow = max(30, min(900, (int) ($config['replay_window_seconds'] ?? 300)));

        if ($providedTs === '' || !ctype_digit($providedTs)) {
            Log::warning('GenericPixPspProvider: webhook rejeitado por ausência ou formato inválido de timestamp.', [
                'gateway_id' => $gateway->id,
                'timestamp_header' => $timestampHeader,
            ]);

            return null;
        }

        $tsInt = (int) $providedTs;
        if ($tsInt <= 0 || abs(time() - $tsInt) > $replayWindow) {
            Log::warning('GenericPixPspProvider: webhook rejeitado por timestamp fora da janela anti-replay.', [
                'gateway_id' => $gateway->id,
                'timestamp_header' => $timestampHeader,
                'replay_window_seconds' => $replayWindow,
            ]);

            return null;
        }

        $rawBody = (string) $request->getContent();
        $signedContent = $this->buildSignedPayload($scheme, $providedTs, $rawBody);

        $cleanSig = strtolower(trim(preg_replace('/^sha256=/i', '', $providedSig) ?? $providedSig));
        $expectedSig = hash_hmac('sha256', $signedContent, $secret);

        if ($cleanSig === '' || !hash_equals($expectedSig, $cleanSig)) {
            Log::warning('GenericPixPspProvider: assinatura HMAC do webhook inválida (ou timestamp/corpo adulterado).', [
                'gateway_id' => $gateway->id,
                'signature_scheme' => $scheme,
            ]);

            return null;
        }

        $payload = $request->all();
        $transactionId = (string) ($payload['transaction_id'] ?? $payload['id'] ?? $payload['txid'] ?? '');
        if ($transactionId === '') {
            return null;
        }

        // Controle persistente e atômico de eventos/mensagens já processadas (anti-replay real)
        $eventIdHeader = (string) ($config['event_id_header'] ?? 'X-Webhook-Event-Id');
        $explicitEventId = trim((string) ($request->header($eventIdHeader, '') ?: ($payload['event_id'] ?? $payload['webhook_id'] ?? '')));
        $eventKey = $explicitEventId !== ''
            ? 'evt:' . hash('sha256', $explicitEventId)
            : 'msg:' . hash('sha256', "{$providedTs}.{$rawBody}.{$cleanSig}");

        if (!$this->claimWebhookEventAtomically($gateway->id, $eventKey, $transactionId, $tsInt)) {
            Log::warning('GenericPixPspProvider: replay de webhook detectado e rejeitado atomicamente.', [
                'gateway_id' => $gateway->id,
                'transaction_id' => $transactionId,
                'event_key' => $eventKey,
            ]);

            return null;
        }

        $rawStatus = (string) ($payload['status'] ?? 'pending');
        $normalizedStatus = $this->normalizeStatus($rawStatus);

        return [
            'transaction_id' => $transactionId,
            'txid' => isset($payload['txid']) ? (string) $payload['txid'] : $transactionId,
            'status' => $normalizedStatus,
            'gateway_status' => $rawStatus,
            'amount' => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'paid_at' => $payload['paid_at'] ?? ($normalizedStatus === 'paid' ? now()->toIso8601String() : null),
            'end_to_end_id' => $payload['end_to_end_id'] ?? $payload['endToEndId'] ?? null,
            'payment_method' => 'pix',
            'reference' => isset($payload['reference']) ? (string) $payload['reference'] : null,
            'event_key' => $eventKey,
        ];
    }

    /**
     * Constrói o conteúdo autenticado pelo HMAC vinculando criptograficamente timestamp e payload bruto.
     */
    protected function buildSignedPayload(string $scheme, string $timestamp, string $rawBody): string
    {
        return match ($scheme) {
            'timestamp_colon_body' => "{$timestamp}:{$rawBody}",
            'body_dot_timestamp' => "{$rawBody}.{$timestamp}",
            default => "{$timestamp}.{$rawBody}",
        };
    }

    /**
     * Registra o evento na tabela `processed_payment_webhooks` de forma atômica (UNIQUE payment_gateway_id + event_key).
     * Retorna false em caso de replay (violação de unicidade) ou fail-closed se a tabela não existir.
     */
    protected function claimWebhookEventAtomically(int $gatewayId, string $eventKey, string $transactionId, int $webhookTimestamp): bool
    {
        if (!Schema::hasTable('processed_payment_webhooks')) {
            Log::error('GenericPixPspProvider: tabela processed_payment_webhooks ausente; webhook rejeitado (fail-closed).', [
                'gateway_id' => $gatewayId,
            ]);

            return false;
        }

        try {
            DB::table('processed_payment_webhooks')->insert([
                'payment_gateway_id' => $gatewayId,
                'event_key' => $eventKey,
                'transaction_id' => $transactionId,
                'webhook_timestamp' => $webhookTimestamp,
                'processed_at' => now(),
            ]);

            return true;
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? '');
            $msg = $e->getMessage();
            if (
                in_array($sqlState, ['23000', '23505'], true)
                || str_contains($msg, 'UNIQUE constraint failed')
                || str_contains($msg, 'Duplicate entry')
            ) {
                return false;
            }

            throw $e;
        }
    }

    public function refundDynamicPixCharge(string $transactionId, ?float $amount = null, ?string $reason = null): array
    {
        $config = $this->gateway->config ?? [];
        $baseUrl = rtrim((string) ($config['api_base_url'] ?? ''), '/');
        $credential = trim((string) ($this->gateway->secret_key ?: ($config['api_key'] ?? $config['client_secret'] ?? '')));

        if ($baseUrl === '' || $credential === '') {
            return [
                'success' => false,
                'refund_id' => null,
                'status' => 'unconfigured',
                'message' => 'PSP PIX não configurado para estorno automático. Realize a devolução diretamente no painel do PSP.',
                'raw_response' => [],
            ];
        }

        $template = '/' . ltrim((string) ($config['refund_endpoint'] ?? '/pix/charges/{id}/refund'), '/');
        $url = $baseUrl . str_replace('{id}', urlencode($transactionId), $template);

        try {
            $response = $this->httpClient($config, $credential)->post($url, array_filter([
                'amount' => $amount !== null ? round($amount, 2) : null,
                'reason' => $reason,
            ], fn ($v) => $v !== null));

            $body = is_array($response->json()) ? $response->json() : [];

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'refund_id' => null,
                    'status' => 'failed',
                    'message' => 'Falha ao estornar PIX no PSP (HTTP ' . $response->status() . ').',
                    'raw_response' => $body,
                ];
            }

            return [
                'success' => true,
                'refund_id' => isset($body['refund_id']) ? (string) $body['refund_id'] : (isset($body['id']) ? (string) $body['id'] : null),
                'status' => (string) ($body['status'] ?? 'refunded'),
                'message' => 'Solicitação de estorno PIX aceita pelo PSP.',
                'raw_response' => $body,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'refund_id' => null,
                'status' => 'error',
                'message' => 'Erro ao comunicar estorno ao PSP PIX: ' . $e->getMessage(),
                'raw_response' => [],
            ];
        }
    }

    public function cancelTransaction(string $identifier): bool
    {
        return true;
    }

    public static function supportedChannels(): array
    {
        return ['portal', 'pdv', 'both'];
    }

    protected function httpClient(array $config, string $credential)
    {
        $client = Http::acceptJson()->timeout(20);
        $authType = strtolower((string) ($config['auth_type'] ?? 'bearer'));

        return match ($authType) {
            'api_key' => $client->withHeaders([
                (string) ($config['api_key_header'] ?? 'X-Api-Key') => $credential,
            ]),
            'basic' => $client->withBasicAuth((string) ($config['client_id'] ?? ''), $credential),
            default => $client->withToken($credential),
        };
    }

    protected function normalizeStatus(string $raw): string
    {
        return match (strtolower(trim($raw))) {
            'paid', 'concluida', 'concluido', 'confirmed', 'approved', 'liquidado', 'settled', 'received' => 'paid',
            'expired', 'expirada', 'expirado', 'removida_pelo_psp' => 'expired',
            'cancelled', 'canceled', 'cancelada', 'cancelado', 'removida_pelo_usuario_recebedor' => 'cancelled',
            default => 'pending',
        };
    }

    protected function renderQrBase64(string $emv): ?string
    {
        try {
            $result = Builder::create()
                ->writer(new PngWriter())
                ->data($emv)
                ->encoding(new Encoding('UTF-8'))
                ->errorCorrectionLevel(new ErrorCorrectionLevelHigh())
                ->size(280)
                ->margin(10)
                ->build();

            return $result->getDataUri();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
