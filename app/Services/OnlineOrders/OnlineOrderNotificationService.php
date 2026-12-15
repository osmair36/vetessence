<?php

namespace App\Services\OnlineOrders;

use App\Models\NotificationLog;
use App\Models\OnlineOrder;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Facades\Log;

class OnlineOrderNotificationService
{
    public const EVENT_ORDER_RECEIVED = 'order_received';
    public const EVENT_DELIVERY_APPROVED_PIX = 'delivery_approved_pix';
    public const EVENT_PIX_CONFIRMED = 'pix_confirmed';
    public const EVENT_PREPARING = 'preparing';
    public const EVENT_READY_FOR_PICKUP = 'ready_for_pickup';
    public const EVENT_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const EVENT_COMPLETED = 'completed';
    public const EVENT_CANCELLED_OR_EXPIRED = 'cancelled_or_expired';

    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly OnlineOrderConfigService $config,
    ) {}

    /**
     * Envia atualização do pedido via WhatsApp respeitando opt-in, configurações e idempotência.
     */
    public function notifyEvent(OnlineOrder $order, string $eventKey): ?NotificationLog
    {
        if (!$this->config->isNotificationEnabled($eventKey)) {
            return null;
        }

        $order->loadMissing(['tutor', 'pet', 'branch', 'items']);
        $tutor = $order->tutor;
        if (!$tutor) {
            return null;
        }

        $idempotencyKey = "online-order:{$order->id}:{$eventKey}";

        // Garante idempotência (evita mensagens duplicadas se webhook/evento repetir)
        $existing = NotificationLog::withoutGlobalScopes()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $phone = $tutor->normalizedWhatsAppPhone();

        // Respeita consentimento explícito LGPD (autorização prévia de WhatsApp + telefone válido)
        if (!$tutor->canReceiveAutoWhatsApp() || !$phone) {
            return $this->recordLog($order, $eventKey, $idempotencyKey, $phone ?? (string) ($tutor->phone ?? ''), 'none', 'skipped', 'Tutor sem autorização para envio automático pelo WhatsApp ou telefone inválido.', '');
        }

        [$templateName, $bodyParams, $message] = $this->buildMessagePayload($order, $eventKey);

        try {
            $result = $this->notificationService->sendWhatsAppTemplate(
                $phone,
                $templateName,
                $bodyParams,
                $message
            );

            return $this->recordLog(
                $order,
                $eventKey,
                $idempotencyKey,
                $phone,
                $result->provider ?: 'whatsapp',
                $result->success ? 'sent' : 'failed',
                $result->success ? null : ($result->error ?: 'Falha no provedor de WhatsApp.'),
                $message
            );
        } catch (\Throwable $e) {
            Log::error('OnlineOrderNotificationService: falha ao enviar WhatsApp', [
                'order_id' => $order->id,
                'event' => $eventKey,
                'error' => $e->getMessage(),
            ]);

            return $this->recordLog(
                $order,
                $eventKey,
                $idempotencyKey,
                $phone,
                'whatsapp',
                'failed',
                $e->getMessage(),
                $message
            );
        }
    }

    /**
     * @return array{0:string, 1:array<int, string>, 2:string}
     */
    private function buildMessagePayload(OnlineOrder $order, string $eventKey): array
    {
        $clinic = branding('clinic_name', 'Amigo Bicho');
        $tutorName = $order->tutor?->name ?? 'Cliente';
        $orderNumber = $order->order_number;
        $totalFormatted = 'R$ ' . number_format((float) $order->total, 2, ',', '.');
        $trackUrl = route('online-store.order.show', ['orderToken' => $order->public_token]);

        return match ($eventKey) {
            self::EVENT_ORDER_RECEIVED => $order->status === OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW
                ? [
                    'amigo_bicho_pedido_recebido',
                    [$tutorName, $orderNumber, $totalFormatted, $trackUrl],
                    "Olá, {$tutorName}! 🐾\n\nRecebemos seu pedido #{$orderNumber} ({$totalFormatted}) na {$clinic}.\n\n📍 Como você escolheu entrega, nossa equipe está conferindo o endereço informado. Assim que aprovado, enviaremos o link com o QR Code PIX para pagamento!\n\nAcompanhe seu pedido: {$trackUrl}",
                ]
                : [
                    'amigo_bicho_pedido_recebido',
                    [$tutorName, $orderNumber, $totalFormatted, $trackUrl],
                    "Olá, {$tutorName}! 🐾\n\nRecebemos seu pedido #{$orderNumber} ({$totalFormatted}) na {$clinic}.\n\n⏳ Seus itens/horários estão reservados por " . $this->config->getReservationTtlMinutes() . " minutos. Conclua o pagamento via PIX pelo link:\n{$trackUrl}",
                ],
            self::EVENT_DELIVERY_APPROVED_PIX => [
                'amigo_bicho_entrega_aprovada_pix',
                [$tutorName, $orderNumber, $totalFormatted, $trackUrl],
                "Olá, {$tutorName}! ✅\n\nSeu endereço de entrega para o pedido #{$orderNumber} foi aprovado pela {$clinic}!\n\n💰 Valor total (com entrega): {$totalFormatted}\n⏳ O PIX e sua reserva ficam válidos por " . $this->config->getReservationTtlMinutes() . " minutos.\n\nAcesse para pagar via PIX: {$trackUrl}",
            ],
            self::EVENT_PIX_CONFIRMED => [
                'amigo_bicho_pix_confirmado',
                [$tutorName, $orderNumber, $totalFormatted, $trackUrl],
                "Olá, {$tutorName}! 🎉\n\nPagamento PIX confirmado para o pedido #{$orderNumber} ({$totalFormatted}) na {$clinic}!\n\nSeus produtos e/ou agendamentos já foram confirmados em nosso sistema.\n\nAcompanhe o andamento: {$trackUrl}",
            ],
            self::EVENT_PREPARING => [
                'amigo_bicho_pedido_preparacao',
                [$tutorName, $orderNumber, $trackUrl],
                "Olá, {$tutorName}! 🐾\n\nSeu pedido #{$orderNumber} já está em preparação/atendimento na {$clinic}.\n\nAcompanhe: {$trackUrl}",
            ],
            self::EVENT_READY_FOR_PICKUP => [
                'amigo_bicho_pedido_pronto_retirada',
                [$tutorName, $orderNumber, $order->branch?->name ?? $clinic, $trackUrl],
                "Olá, {$tutorName}! 📦✨\n\nSeu pedido #{$orderNumber} está PRONTO PARA RETIRADA na unidade " . ($order->branch?->name ?? $clinic) . "!\n\nDetalhes: {$trackUrl}",
            ],
            self::EVENT_OUT_FOR_DELIVERY => [
                'amigo_bicho_pedido_saiu_entrega',
                [$tutorName, $orderNumber, $trackUrl],
                "Olá, {$tutorName}! 🛵💨\n\nSeu pedido #{$orderNumber} SAIU PARA ENTREGA!\n\nAcompanhe: {$trackUrl}",
            ],
            self::EVENT_COMPLETED => [
                'amigo_bicho_pedido_concluido',
                [$tutorName, $orderNumber, $clinic],
                "Olá, {$tutorName}! ❤️🐾\n\nSeu pedido #{$orderNumber} na {$clinic} foi concluído! Muito obrigado pela confiança.",
            ],
            default => [
                'amigo_bicho_pedido_cancelado',
                [$tutorName, $orderNumber, $order->cancellation_reason ?: 'Pedido cancelado/expirado', $clinic],
                "Olá, {$tutorName}.\n\nInformamos que o pedido #{$orderNumber} na {$clinic} foi " . ($order->status === OnlineOrder::STATUS_EXPIRED ? 'expirado por falta de pagamento dentro do prazo' : 'cancelado') . "." . ($order->cancellation_reason ? "\nMotivo: {$order->cancellation_reason}" : '') . "\n\nSe precisar, estamos à disposição!",
            ],
        };
    }

    private function recordLog(
        OnlineOrder $order,
        string $eventKey,
        string $idempotencyKey,
        string $destination,
        string $provider,
        string $status,
        ?string $errorMessage,
        string $message
    ): NotificationLog {
        try {
            return NotificationLog::create([
                'branch_id' => $order->branch_id,
                'online_order_id' => $order->id,
                'idempotency_key' => $idempotencyKey,
                'type' => "online_order_{$eventKey}",
                'channel' => 'whatsapp',
                'provider' => $provider,
                'recipient' => $destination !== '' ? $destination : 'sem-telefone',
                'subject' => "Pedido Online #{$order->order_number}",
                'message' => $message,
                'status' => $status,
                'error_message' => $errorMessage,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('OnlineOrderNotificationService: falha ao gravar NotificationLog', [
                'order_id' => $order->id,
                'event' => $eventKey,
                'error' => $e->getMessage(),
            ]);

            return new NotificationLog([
                'online_order_id' => $order->id,
                'status' => $status,
                'error_message' => $errorMessage,
            ]);
        }
    }
}
