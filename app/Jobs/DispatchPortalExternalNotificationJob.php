<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DispatchPortalExternalNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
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

        // 1. WhatsApp (revalida consentimento LGPD no momento real da execução do Job)
        if ($this->sendWhatsApp && $tutor->canReceiveAutoWhatsApp() && ($tutor->notify_whatsapp ?? true)) {
            $waKey = $baseKey . ':wa';
            if (!$this->alreadySent($waKey)) {
                $waPhone = $tutor->normalizedWhatsAppPhone();
                if ($waPhone) {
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

                    if ($result->success && !in_array('whatsapp', $delivered, true)) {
                        $delivered[] = 'whatsapp';
                    }
                }
            }
        }

        // 2. E-mail (revalida autorização no momento real da execução do Job)
        if ($this->sendEmail && ($tutor->notify_email ?? false) && !empty($tutor->email)) {
            $emailKey = $baseKey . ':email';
            if (!$this->alreadySent($emailKey)) {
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

                if ($result->success && !in_array('email', $delivered, true)) {
                    $delivered[] = 'email';
                }
            }
        }

        $newSummary = implode(',', array_unique($delivered));
        if ($newSummary !== $notification->channel_summary) {
            $notification->forceFill(['channel_summary' => $newSummary])->save();
        }
    }

    protected function alreadySent(string $idempotencyKey): bool
    {
        if (!Schema::hasTable('notification_logs') || !Schema::hasColumn('notification_logs', 'idempotency_key')) {
            return false;
        }

        return NotificationLog::where('idempotency_key', $idempotencyKey)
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

            NotificationLog::create([
                'tutor_id' => $tutor->id,
                'pet_id' => $petId,
                'branch_id' => $branchId,
                'type' => $type,
                'channel' => $channel,
                'destination' => $destination,
                'message' => mb_substr($message, 0, 1000),
                'status' => $status,
                'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 500) : null,
                'idempotency_key' => $idempotencyKey,
                'sent_at' => $status === 'sent' ? now() : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('DispatchPortalExternalNotificationJob: falha ao gravar NotificationLog', [
                'notification_id' => $this->tutorNotificationId,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
