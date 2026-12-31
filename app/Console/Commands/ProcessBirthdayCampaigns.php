<?php

namespace App\Console\Commands;

use App\Models\CommunicationQueue;
use App\Models\Pet;
use App\Models\Setting;
use App\Models\VaccinationReminder;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Console\Command;

class ProcessBirthdayCampaigns extends Command
{
    protected $signature = 'birthday:process';
    protected $description = 'Send birthday greetings to pets respecting LGPD WhatsApp opt-in and configured template';

    public function handle(VaccinationNotificationCenterService $centerService): int
    {
        $birthdaysEnabled = Setting::get('vaccine_reminders.enable_birthdays', '1') === '1';
        $autoSendEnabled = Setting::get('vaccine_reminders.auto_send_enabled', '0') === '1';

        if (!$birthdaysEnabled) {
            $this->info('Felicitações de aniversário desativadas nas configurações.');

            return Command::SUCCESS;
        }

        $pets = Pet::notifiable()
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->with('tutors')
            ->get();

        $sent = 0;

        foreach ($pets as $pet) {
            foreach ($pet->tutors as $tutor) {
                // Evita duplicação caso já exista envio/agendamento de aniversário hoje na fila ou na Central
                $alreadyInQueue = CommunicationQueue::where('pet_id', $pet->id)
                    ->where('tutor_id', $tutor->id)
                    ->whereDate('created_at', today())
                    ->whereIn('status', ['pending', 'sent'])
                    ->exists();

                $alreadyInCenter = VaccinationReminder::where('category', VaccinationReminder::CATEGORY_BIRTHDAY)
                    ->where('pet_id', $pet->id)
                    ->where('tutor_id', $tutor->id)
                    ->whereDate('reference_date', today())
                    ->whereIn('status', [
                        VaccinationReminder::STATUS_PENDING,
                        VaccinationReminder::STATUS_SENT_TO_API,
                        'sent',
                        VaccinationReminder::STATUS_DELIVERED,
                        VaccinationReminder::STATUS_READ,
                        VaccinationReminder::STATUS_MANUAL_NOTIFIED,
                    ])
                    ->exists();

                if ($alreadyInQueue || $alreadyInCenter) {
                    continue;
                }

                // Canal WhatsApp: OBRIGATÓRIO consentimento explícito LGPD (whatsapp_opt_in === true)
                // e envio automático habilitado nas configurações.
                $channel = null;
                $destination = null;

                if ($autoSendEnabled && $tutor->canReceiveAutoWhatsApp()) {
                    $channel = 'whatsapp';
                    $destination = $tutor->normalizedWhatsAppPhone();
                } elseif ($tutor->notify_email && !empty($tutor->email)) {
                    $channel = 'email';
                    $destination = $tutor->email;
                }

                if (!$channel || !$destination) {
                    continue;
                }

                // Obedece rigorosamente o modelo "5. Felicitação de Aniversário (Pet)" + rodapé institucional
                $rendered = $centerService->renderBirthdayMessage($pet, $tutor);
                $message = $rendered['message'] ?? '';
                if (trim($message) === '') {
                    continue;
                }

                CommunicationQueue::create([
                    'pet_id' => $pet->id,
                    'tutor_id' => $tutor->id,
                    'template_id' => null,
                    'channel' => $channel,
                    'destination' => $destination,
                    'message_content' => $message,
                    'scheduled_at' => now(),
                    'status' => 'pending',
                    'branch_id' => $pet->created_at_branch_id,
                ]);
                $sent++;
            }
        }

        $this->info("Enfileirados {$sent} cumprimentos de aniversário.");

        return Command::SUCCESS;
    }
}
