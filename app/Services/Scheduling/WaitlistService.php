<?php

namespace App\Services\Scheduling;

use App\Models\Appointment;
use App\Models\AppointmentWaitlist;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WaitlistService
{
    public function __construct(
        private readonly AppointmentBookingService $bookingService
    ) {}

    public function addEntry(array $data, User $actor): AppointmentWaitlist
    {
        $pet = !empty($data['pet_id']) ? Pet::with('tutors')->find((int) $data['pet_id']) : null;
        $tutorId = !empty($data['tutor_id'])
            ? (int) $data['tutor_id']
            : $pet?->tutors?->first()?->id;

        return AppointmentWaitlist::create([
            'branch_id' => $data['branch_id'] ?? $actor->branch_id,
            'tutor_id' => $tutorId,
            'pet_id' => $pet?->id,
            'preferred_vet_id' => !empty($data['preferred_vet_id']) ? (int) $data['preferred_vet_id'] : null,
            'preferred_resource_id' => !empty($data['preferred_resource_id']) ? (int) $data['preferred_resource_id'] : null,
            'appointment_type' => (string) ($data['appointment_type'] ?? 'consulta'),
            'desired_date' => $data['desired_date'] ?? null,
            'desired_period' => (string) ($data['desired_period'] ?? 'any'),
            'priority' => (string) ($data['priority'] ?? 'normal'),
            'reason' => $data['reason'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => AppointmentWaitlist::STATUS_WAITING,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Registra notificação de disponibilidade de vaga respeitando consentimento LGPD do tutor
     * (sem disparo real de API externa quando não habilitado).
     */
    public function notifyAvailability(AppointmentWaitlist $entry, User $actor, ?string $customMessage = null): array
    {
        if (!in_array($entry->status, [AppointmentWaitlist::STATUS_WAITING, AppointmentWaitlist::STATUS_NOTIFIED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Somente itens em espera podem ser notificados.',
            ]);
        }

        $tutor = $entry->tutor ?? $entry->pet?->tutors?->first();
        $channel = 'internal';
        $allowedExternal = false;

        if ($tutor instanceof Tutor) {
            if ($tutor->whatsapp_opt_in && !empty($tutor->phone)) {
                $channel = 'whatsapp';
                $allowedExternal = true;
            } elseif ($tutor->notify_email && !empty($tutor->email)) {
                $channel = 'email';
                $allowedExternal = true;
            }
        }

        $message = trim((string) ($customMessage ?: 'Vaga disponível na agenda Amigo Bicho para atendimento do seu pet.'));

        $entry->forceFill([
            'status' => AppointmentWaitlist::STATUS_NOTIFIED,
            'notified_at' => now(),
            'notes' => trim(($entry->notes ? $entry->notes . "\n" : '') . "[Notificado em " . now()->format('d/m/Y H:i') . " por {$actor->name} via {$channel}] {$message}"),
        ])->save();

        if (class_exists(NotificationLog::class) && $tutor instanceof Tutor) {
            NotificationLog::create([
                'branch_id' => $entry->branch_id ?? $actor->branch_id,
                'tutor_id' => $tutor->id,
                'pet_id' => $entry->pet_id,
                'channel' => $channel,
                'type' => 'waitlist_slot_available',
                'destination' => $channel === 'whatsapp' ? (string) $tutor->phone : (string) ($tutor->email ?: $tutor->name),
                'sent_at' => now(),
                'status' => $allowedExternal ? 'queued' : 'skipped',
                'message' => $message,
                'error_message' => $allowedExternal ? null : 'Tutor sem opt-in de canal externo; contato registrado para retorno telefônico/manual.',
            ]);
        }

        return [
            'entry' => $entry->fresh(),
            'channel' => $channel,
            'allowed_external' => $allowedExternal,
        ];
    }

    /**
     * Converte item da lista de espera em agendamento real via AppointmentBookingService
     * e remove automaticamente da fila de espera (status = scheduled).
     */
    public function convertToAppointment(AppointmentWaitlist $entry, array $bookingData, User $actor): Appointment
    {
        if (!in_array($entry->status, [AppointmentWaitlist::STATUS_WAITING, AppointmentWaitlist::STATUS_NOTIFIED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Este item da lista de espera já foi processado.',
            ]);
        }

        $petId = (int) ($bookingData['pet_id'] ?? $entry->pet_id);
        if (!$petId) {
            throw ValidationException::withMessages([
                'pet_id' => 'Selecione um pet para efetivar o agendamento.',
            ]);
        }

        return DB::transaction(function () use ($entry, $bookingData, $actor, $petId) {
            $appointment = $this->bookingService->book([
                'pet_id' => $petId,
                'vet_id' => $bookingData['vet_id'] ?? $entry->preferred_vet_id,
                'groomer_id' => $bookingData['groomer_id'] ?? null,
                'resource_id' => $bookingData['resource_id'] ?? $entry->preferred_resource_id,
                'branch_id' => $bookingData['branch_id'] ?? $entry->branch_id ?? $actor->branch_id,
                'date' => $bookingData['date'],
                'time' => $bookingData['time'],
                'duration' => $bookingData['duration'] ?? 30,
                'type' => $bookingData['type'] ?? $entry->appointment_type ?? 'consulta',
                'reason' => $bookingData['reason'] ?? $entry->reason ?? 'Convertido da Lista de Espera',
                'is_fit_in' => (bool) ($bookingData['is_fit_in'] ?? false),
                'fit_in_reason' => $bookingData['fit_in_reason'] ?? null,
            ], $actor);

            $entry->forceFill([
                'status' => AppointmentWaitlist::STATUS_SCHEDULED,
                'converted_appointment_id' => $appointment->id,
            ])->save();

            return $appointment;
        });
    }

    public function cancelEntry(AppointmentWaitlist $entry): AppointmentWaitlist
    {
        $entry->forceFill(['status' => AppointmentWaitlist::STATUS_CANCELLED])->save();

        return $entry->fresh();
    }
}
