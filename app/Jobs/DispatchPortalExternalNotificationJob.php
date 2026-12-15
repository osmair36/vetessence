<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DispatchPortalExternalNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * Backoff progressivo em segundos para retentativas em caso de falha do provedor externo.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function __construct(
        public int $tutorNotificationId,
        public bool $sendWhatsApp = false,
        public bool $sendEmail = false,
        public ?int $branchId = null,
    ) {}

    public function handle(NotificationService $channels): void
    {
        $notification = TutorNotification::with('tutor')->find($this->tutorNotificationId);
        if (!$notification || !$notification->tutor) {
            return;
        }

        /** @var Tutor $tutor */
        $tutor = $notification->tutor;
        $delivered = array_values(array_filter(explode(',', (string) ($notification->channel_summary ?: 'portal'))));
        $baseKey = $notification->idempotency_key ?: ('portal_notif:' . $notification->id);
        $failures = [];

        // 1. WhatsApp (revalida LGPD + trava atômica por canal para idempotência sob execuções simultâneas)
        if ($this->sendWhatsApp && $tutor->canReceiveAutoWhatsApp() && ($tutor->notify_whatsapp ?? true)) {
            $waKey = $baseKey . ':wa';
            $waPhone = $tutor->normalizedWhatsAppPhone();

            if ($waPhone) {
                $waOutcome = $this->executeChannelWithLock($waKey, function () use ($channels, $tutor, $notification, $waPhone, $waKey) {
                    $waMessage = "*{$notification->title}*\n\n{$notification->body}";
                    $result = $channels->send(NotificationChannel::WhatsApp, $waPhone, $waMessage);

                    $this->logAttempt(
                        $tutor,
                        $notification->pet_id,
                        $this->branchId ?? $tutor->created_at_branch_id,
                        'portal_' . $notification->category,
                        'whatsapp',
                        $waPhone,
                        $waMessage,
                        $result->success ? 'sent' : 'failed',
                        $result->error,
                        $waKey
                    );

                    return [
                        'success' => $result->success,
                        'error' => $result->error,
                    ];
                });

                if ($waOutcome['delivered'] && !in_array('whatsapp', $delivered, true)) {
                    $delivered[] = 'whatsapp';
                } elseif (!$waOutcome['delivered'] && !$waOutcome['skipped_locked']) {
                    $failures[] = 'whatsapp: ' . ($waOutcome['error'] ?: 'falha no provedor');
                }
            }
        }

        // 2. E-mail (revalida autorização + trava atômica por canal)
        if ($this->sendEmail && ($tutor->notify_email ?? false) && !empty($tutor->email)) {
            $emailKey = $baseKey . ':email';

            $emailOutcome = $this->executeChannelWithLock($emailKey, function () use ($channels, $tutor, $notification, $emailKey) {
                $result = $channels->send(
                    NotificationChannel::Email,
                    $tutor->email,
                    $notification->body,
                    $notification->title
                );

                $this->logAttempt(
                    $tutor,
                    $notification->pet_id,
                    $this->branchId ?? $tutor->created_at_branch_id,
                    'portal_' . $notification->category,
                    'email',
                    $tutor->email,
                    $notification->body,
                    $result->success ? 'sent' : 'failed',
                    $result->error,
                    $emailKey
                );

                return [
                    'success' => $result->success,
                    'error' => $result->error,
                ];
            });

            if ($emailOutcome['delivered'] && !in_array('email', $delivered, true)) {
                $delivered[] = 'email';
            } elseif (!$emailOutcome['delivered'] && !$emailOutcome['skipped_locked']) {
                $failures[] = 'email: ' . ($emailOutcome['error'] ?: 'falha no provedor');
            }
        }

        $newSummary = implode(',', array_unique($delivered));
        if ($newSummary !== $notification->channel_summary) {
            $notification->forceFill(['channel_summary' => $newSummary])->save();
        }

        // Se algum canal falhou, lança exceção para acionar efetivamente o mecanismo de retentativas + backoff
        // do Laravel Queue (e registrar em failed_jobs após esgotar $this->tries). Canais já entregues não
        // serão reenviados na próxima tentativa graças à verificação de idempotência `alreadySent()`.
        if (!empty($failures)) {
            throw new RuntimeException(
                'Falha no envio externo da notificação #' . $notification->id . ': ' . implode(' | ', $failures)
            );
        }
    }

    /**
     * Executa o envio de um canal protegido por lock atômico e checagem de idempotência `sent`,
     * evitando duplicidade tanto em retentativas quanto em workers concorrentes.
     *
     * @param  callable(): array{success: bool, error: ?string}  $sender
     * @return array{delivered: bool, skipped_locked: bool, error: ?string}
     */
    protected function executeChannelWithLock(string $channelKey, callable $sender): array
    {
        $lockName = 'portal-notif-channel:' . hash('sha256', $channelKey);

        try {
            return Cache::lock($lockName, 30)->block(5, function () use ($channelKey, $sender) {
                if ($this->alreadySent($channelKey)) {
                    return [
                        'delivered' => true,
                        'skipped_locked' => false,
                        'error' => null,
                    ];
                }

                $result = $sender();

                return [
                    'delivered' => (bool) ($result['success'] ?? false),
                    'skipped_locked' => false,
                    'error' => $result['error'] ?? null,
                ];
            });
        } catch (LockTimeoutException $e) {
            Log::warning('DispatchPortalExternalNotificationJob: canal em processamento concorrente; aguardando próxima tentativa.', [
                'notification_id' => $this->tutorNotificationId,
                'channel_key' => $channelKey,
            ]);

            return [
                'delivered' => false,
                'skipped_locked' => false,
                'error' => 'Canal bloqueado por execução concorrente; reagendando retentativa.',
            ];
        }
    }

    protected function alreadySent(string $idempotencyKey): bool
    {
        if (!Schema::hasTable('notification_logs') || !Schema::hasColumn('notification_logs', 'idempotency_key')) {
            return false;
        }

        return NotificationLog::withoutBranch()
            ->where('idempotency_key', $idempotencyKey)
            ->where('status', 'sent')
            ->exists();
    }

    protected function logAttempt(
        Tutor $tutor,
        ?int $petId,
        ?int $branchId,
        string $type,
        string $channel,
        string $destination,
        string $message,
        string $status,
        ?string $errorMessage,
        ?string $idempotencyKey
    ): void {
        try {
            if (!Schema::hasTable('notification_logs')) {
                return;
            }

            $attributes = [
                'tutor_id' => $tutor->id,
                'pet_id' => $petId,
                'branch_id' => $branchId,
                'type' => $type,
                'channel' => $channel,
                'destination' => $destination,
                'message' => mb_substr($message, 0, 1000),
                'status' => $status,
                'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 500) : null,
                'sent_at' => now(),
            ];

            if ($idempotencyKey !== null && Schema::hasColumn('notification_logs', 'idempotency_key')) {
                NotificationLog::withoutBranch()->updateOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    $attributes
                );
                return;
            }

            NotificationLog::create($attributes);
        } catch (\Throwable $e) {
            Log::warning('DispatchPortalExternalNotificationJob: falha ao gravar NotificationLog', [
                'notification_id' => $this->tutorNotificationId,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
