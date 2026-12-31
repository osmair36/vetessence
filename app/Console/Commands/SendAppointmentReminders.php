<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\CommunicationQueue;
use App\Models\CommunicationTemplate;
use Illuminate\Console\Command;
use Carbon\Carbon;

class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:remind {--days=1 : Days ahead to remind}';
    protected $description = 'Queue appointment reminders via CommunicationQueue';

    public function handle()
    {
        $days = (int) $this->option('days');
        $targetDate = Carbon::today()->addDays($days);

        $appointments = Appointment::with(['pet.tutors', 'branch'])
            ->whereDate('date', $targetDate)
            ->where('status', 'scheduled')
            ->where('type', '!=', 'grooming') // Banho & Tosa usa a Central WhatsApp com idempotência e LGPD
            ->get();

        $this->info("Encontrada(s) {$appointments->count()} consulta(s) para lembrete.");

        $template = CommunicationTemplate::where('type', 'appointment_reminder')->first();

        foreach ($appointments as $appointment) {
            if (!$appointment->pet || !$appointment->pet->is_active || $appointment->pet->notifications_disabled) {
                continue;
            }

            foreach ($appointment->pet->tutors as $tutor) {
                // WhatsApp exige autorização explícita LGPD (whatsapp_opt_in === true)
                $channel = null;
                $destination = null;

                if ($tutor->canReceiveAutoWhatsApp()) {
                    $channel = 'whatsapp';
                    $destination = $tutor->normalizedWhatsAppPhone();
                } elseif ($tutor->notify_email && !empty($tutor->email)) {
                    $channel = 'email';
                    $destination = $tutor->email;
                }

                if (!$channel || !$destination) {
                    continue;
                }

                $time = $appointment->time instanceof Carbon ? $appointment->time->format('H:i') : $appointment->time;
                $message = "Olá {$tutor->name}! Lembramos que {$appointment->pet->name} tem consulta agendada para {$appointment->date->format('d/m/Y')} às {$time}. Confirme sua presença!";

                CommunicationQueue::create([
                    'tutor_id' => $tutor->id,
                    'pet_id' => $appointment->pet_id,
                    'template_id' => $template ? $template->id : null,
                    'channel' => $channel,
                    'destination' => $destination,
                    'message_content' => $message,
                    'status' => 'pending',
                    'branch_id' => $appointment->branch_id,
                ]);

                $this->line("Lembrete enfileirado para {$tutor->name} / {$appointment->pet->name}");
            }
        }

        return Command::SUCCESS;
    }
}
