<?php

namespace App\Console\Commands;

use App\Models\CommunicationQueue;
use App\Models\CommunicationTemplate;
use App\Models\Pet;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProcessRecallCampaigns extends Command
{
    protected $signature = 'recall:process';
    protected $description = 'Process recall campaigns for overdue vaccinations';

    public function handle()
    {
        $templates = CommunicationTemplate::where('type', 'recall')->where('is_active', true)->get();

        $processed = 0;

        $pets = Pet::notifiable()->whereHas('vaccinations', function ($q) {
            $q->whereNotNull('next_date')
              ->where('next_date', '<', now()->subDays(7));
        })->with('tutors', 'vaccinations')->get();

        foreach ($pets as $pet) {
            $lastVaccine = $pet->vaccinations()
                ->whereNotNull('next_date')
                ->latest('next_date')
                ->first();

            if (!$lastVaccine) continue;

            $alreadyNotified = CommunicationQueue::where('pet_id', $pet->id)
                ->whereIn('status', ['pending', 'sent'])
                ->where('created_at', '>=', now()->subDays(30))
                ->exists();

            if ($alreadyNotified) continue;

            foreach ($pet->tutors as $tutor) {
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

                if (!$channel || !$destination) continue;

                $template = $templates->firstWhere('channel', $channel);
                $message = $template
                    ? str_replace(['{pet_name}', '{vaccine_name}'], [$pet->name, $lastVaccine->vaccine], $template->content)
                    : "Olá, lembrete: seu pet {$pet->name} está com a vacina {$lastVaccine->vaccine} atrasada. Procure-nos para atualização.";

                CommunicationQueue::create([
                    'pet_id' => $pet->id,
                    'tutor_id' => $tutor->id,
                    'template_id' => $template?->id,
                    'channel' => $channel,
                    'destination' => $destination,
                    'message_content' => $message,
                    'scheduled_at' => now(),
                    'status' => 'pending',
                ]);
                $processed++;
            }
        }

        $this->info("Processadas {$processed} notificações de recall.");
    }
}
