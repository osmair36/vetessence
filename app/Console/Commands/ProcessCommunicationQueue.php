<?php

namespace App\Console\Commands;

use App\Models\CommunicationQueue;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService;
use App\Services\Notification\WhatsApp\MyZapClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ProcessCommunicationQueue extends Command
{
    protected $signature = 'queue:process {--limit=50 : Max items to process per run}';
    protected $description = 'Process pending communication queue items';

    public function handle(NotificationService $notificationService)
    {
        // Evita duplicidade caso outra execucao do agendador dispare em paralelo.
        $lock = Cache::lock('notificacoes:fila', 3600);
        if (! $lock->get()) {
            $this->info('A fila já está sendo processada.');
            return Command::SUCCESS;
        }

        try {
            return $this->processar($notificationService);
        } finally {
            $lock->release();
        }
    }

    private function processar(NotificationService $notificationService): int
    {
        $limit = (int) $this->option('limit');
        $sent = 0;
        $failed = 0;

        $items = CommunicationQueue::whereNull('sent_at')
            ->where('scheduled_at', '<=', now())
            ->where('status', 'pending')
            // MyZap desconectado/offline: mantem WhatsApp pendente e segue outros canais.
            ->when(
                MyZapClient::aguardandoConexao(),
                fn ($query) => $query->where('channel', '!=', 'whatsapp')
            )
            ->limit($limit)
            ->get();

        if ($items->isEmpty()) {
            $this->info('Nenhum item pendente na fila.');
            return Command::SUCCESS;
        }

        foreach ($items as $item) {
            $channel = NotificationChannel::tryFrom($item->channel);

            if (!$channel) {
                $item->update(['status' => 'failed', 'error_message' => 'Canal não suportado']);
                $failed++;
                continue;
            }

            $subject = null;
            if ($channel === NotificationChannel::Email) {
                $template = $item->template;
                $subject = $template?->subject ?? 'Comunicação';
            }

            $metaService = app(MetaWhatsAppTemplateService::class);
            $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
            $template = $item->template;

            if ($channel === NotificationChannel::WhatsApp) {
                // Bloqueio global LGPD: nenhuma notificação WhatsApp sai para tutor sem autorização explícita
                $tutor = $item->tutor;
                if ($tutor && $tutor->whatsapp_opt_in !== true) {
                    $item->update([
                        'status' => 'cancelled',
                        'error_message' => 'Envio bloqueado (LGPD): tutor não autorizado a receber mensagens por WhatsApp.',
                    ]);
                    continue;
                }

                $cta = $ctaService->isEnabled()
                    ? $ctaService->resolveForTutor($item->tutor, $item->pet, $item->branch_id ?? null, 'whatsapp_queue')
                    : null;

                if ($metaService->isTemplatesModeEnabled() && $template?->type === 'appointment_reminder') {
                    $entry = $metaService->getRegistry()['appointment_reminder'] ?? null;
                    $tutorName = trim((string) ($item->tutor?->getRawOriginal('name') ?: $item->tutor?->name ?: 'Tutor'));
                    $petName = trim((string) ($item->pet?->name ?? 'Pet'));
                    preg_match('/(\d{2}\/\d{2}\/\d{4})/', (string) $item->message_content, $dateMatch);
                    preg_match('/(\d{2}:\d{2})/', (string) $item->message_content, $timeMatch);
                    $clinicName = branding('clinic_name', 'Clínica Veterinária Amigo Bicho');

                    $params = $metaService->buildBodyParameters('appointment_reminder', [
                        '{NOME_TUTOR}' => $tutorName,
                        '{NOME_ANIMAL}' => $petName,
                        '{DATA_AGENDAMENTO}' => $dateMatch[1] ?? now()->format('d/m/Y'),
                        '{HORARIO_AGENDAMENTO}' => $timeMatch[1] ?? '-',
                        '{CLINICA}' => $clinicName,
                        '{NOME_CLINICA}' => $clinicName,
                    ]);

                    $result = $notificationService->sendWhatsAppTemplate(
                        $item->destination,
                        $entry['meta_name'] ?? 'amigo_bicho_lembrete_consulta',
                        $params,
                        $item->message_content,
                        $entry['language'] ?? null,
                        $cta['token'] ?? null,
                        $cta['url'] ?? null,
                        $cta['button_text'] ?? null,
                        $cta['footer_text'] ?? null
                    );
                } else {
                    $result = $notificationService->sendWhatsAppWithStoreCta(
                        $item->destination,
                        $item->message_content,
                        $item->tutor,
                        $item->pet,
                        $item->branch_id ?? null,
                        'whatsapp_queue'
                    );
                }
            } else {
                $result = $notificationService->send(
                    $channel,
                    $item->destination,
                    $item->message_content,
                    $subject
                );
            }

            if ($result->success) {
                $item->update(['sent_at' => now(), 'status' => 'sent']);
                $sent++;
            } else {
                $item->update(['status' => 'failed', 'error_message' => $result->error ?? 'Provedor rejeitou']);
                $failed++;
            }
        }

        $this->info("Fila processada: {$sent} enviados, {$failed} falhas.");
        return Command::SUCCESS;
    }
}
