<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use App\Models\VaccinationReminder;
use App\Models\Pet;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use Illuminate\Http\Request;

class VaccinationReminderController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:lembrete-vacinas');
    }

    public function index(Request $request)
    {
        $query = VaccinationReminder::with(['vaccination', 'pet']);

        if ($request->search) {
            $query->whereHas('pet', function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%");
            });
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        $reminders = $query->orderBy('scheduled_date', 'desc')->get();

        $pets = Pet::where('is_active', true)->orderBy('name')->get();

        return view('vaccination-reminders.index', compact('reminders', 'pets'));
    }

    public function create()
    {
        return redirect()->route('vaccination-reminders.index');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'vaccination_id' => 'required|exists:vaccinations,id',
            'pet_id' => 'required|exists:pets,id',
            'scheduled_date' => 'required|date',
            'channel' => 'nullable|string|max:20',
            'status' => 'required|string|max:20',
            'notes' => 'nullable|string|max:500',
        ]);

        VaccinationReminder::create($validated);

        return redirect()->route('vaccination-reminders.index')
            ->with('success', 'Lembrete de vacina cadastrado!');
    }

    public function show(VaccinationReminder $vaccinationReminder)
    {
        $vaccinationReminder->load(['vaccination', 'pet']);
        return view('vaccination-reminders.show', compact('vaccinationReminder'));
    }

    public function edit($vaccinationReminder)
    {
        return redirect()->route('vaccination-reminders.index');
    }

    public function update(Request $request, VaccinationReminder $vaccinationReminder)
    {
        $validated = $request->validate([
            'vaccination_id' => 'required|exists:vaccinations,id',
            'pet_id' => 'required|exists:pets,id',
            'scheduled_date' => 'required|date',
            'sent_at' => 'nullable|date',
            'channel' => 'nullable|string|max:20',
            'status' => 'required|string|max:20',
            'error_message' => 'nullable|string|max:500',
        ]);

        $vaccinationReminder->update($validated);

        return redirect()->route('vaccination-reminders.index')
            ->with('success', 'Lembrete de vacina atualizado!');
    }

    public function send(VaccinationReminder $vaccinationReminder)
    {
        $vaccinationReminder->load(['vaccination', 'pet.tutors']);

        if (!$vaccinationReminder->pet || !$vaccinationReminder->pet->canReceiveNotifications()) {
            $vaccinationReminder->update([
                'status' => VaccinationReminder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_reason' => 'Animal inativado ou com notificações desativadas',
            ]);

            return redirect()->route('vaccination-reminders.index')
                ->with('warning', 'Envio bloqueado: a ficha deste animal está inativa ou com notificações desativadas.');
        }

        $tutor = $vaccinationReminder->pet->tutors->first();

        if (!$tutor) {
            return redirect()->route('vaccination-reminders.index')
                ->with('error', 'Pet não possui tutor cadastrado.');
        }

        $channel = $vaccinationReminder->channel ?? 'email';
        $destination = match ($channel) {
            'whatsapp' => $tutor->normalizedWhatsAppPhone(),
            'sms' => $tutor->phone,
            default => $tutor->email,
        };

        if (!$destination) {
            $vaccinationReminder->update([
                'status' => 'failed',
                'error_message' => "Tutor não possui {$channel} cadastrado.",
            ]);

            NotificationLog::create([
                'pet_id' => $vaccinationReminder->pet_id,
                'tutor_id' => $tutor->id,
                'type' => 'vaccine_reminder',
                'channel' => $channel,
                'destination' => $channel === 'email' ? $tutor->email : $tutor->phone,
                'sent_at' => now(),
                'status' => 'failed',
                'message' => "Lembrete de vacina: {$vaccinationReminder->vaccination->vaccine} para {$vaccinationReminder->pet->name}",
                'error_message' => "Tutor não possui {$channel} cadastrado.",
                'branch_id' => $vaccinationReminder->pet->created_at_branch_id,
            ]);

            return redirect()->route('vaccination-reminders.index')
                ->with('error', "Tutor não possui {$channel} cadastrado.");
        }

        $message = "Olá {$tutor->name},\n\n" .
            "Lembrando que a vacina {$vaccinationReminder->vaccination->vaccine} do pet {$vaccinationReminder->pet->name} " .
            "está agendada para o dia {$vaccinationReminder->scheduled_date->format('d/m/Y')}.\n\n" .
            "Por favor, entre em contato para confirmar o atendimento.\n\n" .
            "Att,\nAmigo Bicho";

        $service = app(NotificationService::class);
        $metaService = app(\App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService::class);
        $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);

        if ($channel === 'whatsapp' && $tutor->whatsapp_opt_in !== true) {
            $lgpdError = 'Envio bloqueado (LGPD): o tutor precisa estar marcado como "Autorizado pelo tutor" no cadastro para receber mensagens por WhatsApp.';
            $vaccinationReminder->update([
                'status' => 'cancelled',
                'error_message' => $lgpdError,
            ]);

            return redirect()->route('vaccination-reminders.index')
                ->with('error', $lgpdError);
        }

        if ($channel === 'whatsapp') {
            $cta = $ctaService->isEnabled()
                ? $ctaService->resolveForTutor($tutor, $vaccinationReminder->pet, $vaccinationReminder->pet->created_at_branch_id, 'whatsapp_reminder')
                : null;

            if ($metaService->isTemplatesModeEnabled()) {
                $slotKey = $metaService->slotKeyForReminderType(
                    (string) ($vaccinationReminder->reminder_type ?: VaccinationReminder::TYPE_DUE_TODAY),
                    $vaccinationReminder->category
                );
                $entry = $metaService->getRegistry()[$slotKey] ?? null;
                $clinicName = branding('clinic_name', 'Clínica Veterinária Amigo Bicho');
                $replacements = [
                    '{NOME_TUTOR}' => trim((string) ($tutor->getRawOriginal('name') ?: $tutor->name)),
                    '{NOME_ANIMAL}' => trim((string) ($vaccinationReminder->pet->name ?? 'Pet')),
                    '{NOME_VACINA}' => trim((string) ($vaccinationReminder->vaccination->vaccine ?? 'Vacina')),
                    '{DATA_VACINACAO}' => $vaccinationReminder->scheduled_date ? $vaccinationReminder->scheduled_date->format('d/m/Y') : '',
                    '{CLINICA}' => $clinicName,
                    '{NOME_CLINICA}' => $clinicName,
                ];
                $params = $metaService->buildBodyParameters($slotKey, $replacements);
                $result = $service->sendWhatsAppTemplate(
                    $destination,
                    $entry['meta_name'] ?? 'amigo_bicho_vacina_hoje',
                    $params,
                    $message,
                    $entry['language'] ?? null,
                    $cta['token'] ?? null,
                    $cta['url'] ?? null,
                    $cta['button_text'] ?? null,
                    $cta['footer_text'] ?? null
                );
            } else {
                $result = $service->sendWhatsAppWithStoreCta(
                    $destination,
                    $message,
                    $tutor,
                    $vaccinationReminder->pet,
                    $vaccinationReminder->pet->created_at_branch_id,
                    'whatsapp_reminder'
                );
            }
        } else {
            $result = $service->send(
                NotificationChannel::from($channel),
                $destination,
                $message,
                "Lembrete de Vacina - {$vaccinationReminder->pet->name}"
            );
        }

        if ($result->success) {
            $vaccinationReminder->update([
                'status' => 'sent',
                'sent_at' => now(),
                'error_message' => null,
            ]);

            NotificationLog::create([
                'pet_id' => $vaccinationReminder->pet_id,
                'tutor_id' => $tutor->id,
                'type' => 'vaccine_reminder',
                'channel' => $channel,
                'destination' => $destination,
                'sent_at' => now(),
                'status' => 'sent',
                'message' => "Lembrete de vacina enviado: {$vaccinationReminder->vaccination->vaccine} para {$vaccinationReminder->pet->name}",
                'error_message' => null,
                'branch_id' => $vaccinationReminder->pet->created_at_branch_id,
            ]);

            return redirect()->route('vaccination-reminders.index')
                ->with('success', 'Lembrete enviado com sucesso!');
        }

        $vaccinationReminder->update([
            'status' => 'failed',
            'error_message' => $result->error ?? 'Erro desconhecido ao enviar.',
        ]);

        NotificationLog::create([
            'pet_id' => $vaccinationReminder->pet_id,
            'tutor_id' => $tutor->id,
            'type' => 'vaccine_reminder',
            'channel' => $channel,
            'destination' => $destination,
            'sent_at' => now(),
            'status' => 'failed',
            'message' => "Lembrete de vacina: {$vaccinationReminder->vaccination->vaccine} para {$vaccinationReminder->pet->name}",
            'error_message' => $result->error ?? 'Erro desconhecido ao enviar.',
            'branch_id' => $vaccinationReminder->pet->created_at_branch_id,
        ]);

        return redirect()->route('vaccination-reminders.index')
            ->with('error', 'Erro ao enviar lembrete: ' . ($result->error ?? 'Erro desconhecido.'));
    }

    public function destroy(VaccinationReminder $vaccinationReminder)
    {
        $vaccinationReminder->delete();

        return redirect()->route('vaccination-reminders.index')
            ->with('success', 'Lembrete de vacina excluído!');
    }
}
