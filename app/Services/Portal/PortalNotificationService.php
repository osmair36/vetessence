<?php

namespace App\Services\Portal;

use App\Models\NotificationLog;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Facades\Schema;

class PortalNotificationService
{
    public function __construct(
        protected NotificationService $channels,
        protected TutorPortalAuditLogger $audit
    ) {}

    /**
     * Cria uma notificação interna no Portal do Tutor (idempotente) e opcionalmente
     * dispara nos canais externos configurados respeitando rigorosamente o consentimento LGPD.
     *
     * @param  array{
     *   pet_id?: ?int,
     *   action_url?: ?string,
     *   action_label?: ?string,
     *   idempotency_key?: ?string,
     *   metadata?: array<string, mixed>,
     *   send_whatsapp?: bool,
     *   send_email?: bool,
     *   branch_id?: ?int,
     *   bypass_preference?: bool
     * }  $options
     */
    public function notify(
        Tutor $tutor,
        string $category,
        string $title,
        string $body,
        array $options = []
    ): ?TutorNotification {
        if (!Schema::hasTable('tutor_notifications')) {
            return null;
        }

        $idempotencyKey = isset($options['idempotency_key']) && trim((string) $options['idempotency_key']) !== ''
            ? trim((string) $options['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = TutorNotification::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        $bypassPreference = (bool) ($options['bypass_preference'] ?? false);
        if (!$bypassPreference && !$this->allowsCategory($tutor, $category)) {
            return null;
        }

        $deliveredChannels = ['portal'];

        // Envio opcional via WhatsApp (somente com consentimento explícito LGPD + notify_whatsapp)
        if (!empty($options['send_whatsapp']) && $tutor->canReceiveAutoWhatsApp() && ($tutor->notify_whatsapp ?? true)) {
            $waPhone = $tutor->normalizedWhatsAppPhone();
            if ($waPhone) {
                $waMessage = "*{$title}*\n\n{$body}";
                $result = $this->channels->send(NotificationChannel::WhatsApp, $waPhone, $waMessage);

                $this->logChannelAttempt(
                    $tutor,
                    $options['pet_id'] ?? null,
                    $options['branch_id'] ?? $tutor->created_at_branch_id,
                    'portal_' . $category,
                    'whatsapp',
                    $waPhone,
                    $waMessage,
                    $result->success ? 'sent' : 'failed',
                    $result->error,
                    $idempotencyKey ? $idempotencyKey . ':wa' : null
                );

                if ($result->success) {
                    $deliveredChannels[] = 'whatsapp';
                }
            }
        }

        // Envio opcional via E-mail (somente se autorizado pelo tutor e com e-mail válido)
        if (!empty($options['send_email']) && ($tutor->notify_email ?? false) && !empty($tutor->email)) {
            $result = $this->channels->send(NotificationChannel::Email, $tutor->email, $body, $title);

            $this->logChannelAttempt(
                $tutor,
                $options['pet_id'] ?? null,
                $options['branch_id'] ?? $tutor->created_at_branch_id,
                'portal_' . $category,
                'email',
                $tutor->email,
                $body,
                $result->success ? 'sent' : 'failed',
                $result->error,
                $idempotencyKey ? $idempotencyKey . ':email' : null
            );

            if ($result->success) {
                $deliveredChannels[] = 'email';
            }
        }

        return TutorNotification::create([
            'tutor_id' => $tutor->id,
            'pet_id' => $options['pet_id'] ?? null,
            'category' => $category,
            'title' => mb_substr($title, 0, 180),
            'body' => $body,
            'action_url' => $options['action_url'] ?? null,
            'action_label' => $options['action_label'] ?? null,
            'channel_summary' => implode(',', $deliveredChannels),
            'idempotency_key' => $idempotencyKey,
            'metadata' => $options['metadata'] ?? null,
        ]);
    }

    public function unreadCount(Tutor $tutor): int
    {
        if (!Schema::hasTable('tutor_notifications')) {
            return 0;
        }

        return TutorNotification::where('tutor_id', $tutor->id)->unread()->count();
    }

    public function markAllRead(Tutor $tutor): int
    {
        if (!Schema::hasTable('tutor_notifications')) {
            return 0;
        }

        return TutorNotification::where('tutor_id', $tutor->id)
            ->unread()
            ->update(['read_at' => now()]);
    }

    public function allowsCategory(Tutor $tutor, string $category): bool
    {
        if ($category === TutorNotification::CATEGORY_ACCOUNT) {
            return true;
        }

        $columnMap = [
            TutorNotification::CATEGORY_APPOINTMENT => 'portal_notify_appointments',
            TutorNotification::CATEGORY_VACCINATION => 'portal_notify_vaccines',
            TutorNotification::CATEGORY_EXAM => 'portal_notify_exams',
            TutorNotification::CATEGORY_ORDER => 'portal_notify_orders',
        ];

        $col = $columnMap[$category] ?? null;
        if ($col === null || !Schema::hasColumn('tutors', $col)) {
            return true;
        }

        return $tutor->{$col} !== false;
    }

    public function updatePreferences(Tutor $tutor, array $input, ?string $ip = null): Tutor
    {
        $old = [
            'whatsapp_opt_in' => (bool) $tutor->whatsapp_opt_in,
            'notify_whatsapp' => (bool) $tutor->notify_whatsapp,
            'notify_email' => (bool) $tutor->notify_email,
            'portal_notify_appointments' => (bool) ($tutor->portal_notify_appointments ?? true),
            'portal_notify_vaccines' => (bool) ($tutor->portal_notify_vaccines ?? true),
            'portal_notify_exams' => (bool) ($tutor->portal_notify_exams ?? true),
            'portal_notify_orders' => (bool) ($tutor->portal_notify_orders ?? true),
            'portal_notify_marketing' => (bool) ($tutor->portal_notify_marketing ?? false),
        ];

        $newWaOptIn = (bool) ($input['whatsapp_opt_in'] ?? false);
        $updates = [
            'whatsapp_opt_in' => $newWaOptIn,
            'notify_whatsapp' => $newWaOptIn && (bool) ($input['notify_whatsapp'] ?? $newWaOptIn),
            'notify_email' => (bool) ($input['notify_email'] ?? false),
            'portal_notify_appointments' => (bool) ($input['portal_notify_appointments'] ?? false),
            'portal_notify_vaccines' => (bool) ($input['portal_notify_vaccines'] ?? false),
            'portal_notify_exams' => (bool) ($input['portal_notify_exams'] ?? false),
            'portal_notify_orders' => (bool) ($input['portal_notify_orders'] ?? false),
            'portal_notify_marketing' => (bool) ($input['portal_notify_marketing'] ?? false),
        ];

        if ($newWaOptIn && !$old['whatsapp_opt_in']) {
            $updates['whatsapp_opt_in_at'] = now();
            $updates['whatsapp_opt_out_at'] = null;
            $updates['whatsapp_opt_in_source'] = 'portal_tutor';
        } elseif (!$newWaOptIn && $old['whatsapp_opt_in']) {
            $updates['whatsapp_opt_out_at'] = now();
        }

        $tutor->forceFill($updates)->save();

        $this->audit->log('portal_notification_preferences_updated', $tutor, [
            'old' => $old,
            'new' => $updates,
        ], $ip);

        return $tutor->fresh();
    }

    protected function logChannelAttempt(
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
            report($e);
        }
    }
}
