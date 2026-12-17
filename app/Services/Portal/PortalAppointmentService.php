<?php

namespace App\Services\Portal;

use App\Models\Appointment;
use App\Models\OnlineSlotReservation;
use App\Models\Tutor;
use App\Models\User;
use App\Services\VetAvailabilityService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\SchemaCache as Schema;
use Illuminate\Validation\ValidationException;

class PortalAppointmentService
{
    public function __construct(
        protected VetAvailabilityService $availability,
        protected TutorPortalAuditLogger $audit
    ) {}

    public function minLeadMinutes(): int
    {
        return max(0, (int) config('portal.appointments.min_lead_minutes', 60));
    }

    public function minCancelHours(): int
    {
        return max(0, (int) config('portal.appointments.min_cancel_hours', 4));
    }

    public function maxAdvanceDays(): int
    {
        return max(7, (int) config('portal.appointments.max_advance_days', 60));
    }

    public function defaultDuration(): int
    {
        return max(15, (int) config('portal.appointments.default_duration_minutes', 30));
    }

    public function book(Tutor $tutor, array $data, ?string $ip = null): Appointment
    {
        $pet = $tutor->pets()
            ->where('pets.id', $data['pet_id'])
            ->where('pets.is_active', true)
            ->first();

        if (!$pet) {
            throw ValidationException::withMessages([
                'pet_id' => 'Pet não encontrado ou inativo em seu cadastro.',
            ]);
        }

        $date = (string) $data['date'];
        $time = (string) $data['time'];
        $vetId = (int) $data['vet_id'];
        $branchId = (int) $data['branch_id'];
        $duration = $this->defaultDuration();

        $this->validateBookingWindow($date, $time);

        $lockKey = "slot-booking:vet:{$vetId}:{$date}";
        try {
            $appointment = Cache::lock($lockKey, 15)->block(8, function () use ($data, $pet, $vetId, $branchId, $date, $time, $duration) {
                return DB::transaction(function () use ($data, $pet, $vetId, $branchId, $date, $time, $duration) {
                    $this->acquireVetDbWriteLock($vetId);

                    if (!$this->availability->isSlotAvailable($vetId, $date, $time, $duration, $branchId, $this->minLeadMinutes())) {
                        throw ValidationException::withMessages([
                            'time' => 'Este horário não está mais disponível. Por favor, selecione outro horário.',
                        ]);
                    }

                    // Verificação explícita transacional contra conflito concorrente (sobreposição parcial ou total)
                    if ($this->hasOverlap($vetId, $date, $time, $duration)) {
                        throw ValidationException::withMessages([
                            'time' => 'Este horário acabou de ser reservado. Por favor, escolha outro horário.',
                        ]);
                    }

                    $allowedTypes = array_keys((array) config('portal.appointments.allowed_types', ['consulta' => 'Consulta']));
                    $type = in_array($data['type'] ?? 'consulta', $allowedTypes, true) ? (string) $data['type'] : 'consulta';

                    $attributes = [
                        'pet_id' => $pet->id,
                        'vet_id' => $vetId,
                        'branch_id' => $branchId,
                        'date' => $date,
                        'time' => $time,
                        'duration' => $duration,
                        'type' => $type,
                        'reason' => trim((string) ($data['reason'] ?? '')) ?: 'Agendamento pelo Portal do Tutor',
                        'status' => 'scheduled',
                        'booked_via_portal' => true,
                    ];

                    if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                        $attributes['slot_lock_key'] = Appointment::buildSlotLockKey($vetId, $date, $time);
                    }

                    return Appointment::create($attributes);
                }, 3);
            });
        } catch (LockTimeoutException $e) {
            throw ValidationException::withMessages([
                'time' => 'Outro atendimento está reservando este horário no momento. Tente novamente em instantes.',
            ]);
        } catch (QueryException $e) {
            if ($this->isSlotUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'time' => 'Este horário acabou de ser reservado. Por favor, escolha outro horário.',
                ]);
            }
            throw $e;
        }

        $this->audit->log('portal_appointment_booked', $tutor, [
            'appointment_id' => $appointment->id,
            'pet_id' => $pet->id,
            'vet_id' => $vetId,
            'branch_id' => $branchId,
            'date' => $date,
            'time' => $time,
            'type' => $appointment->type,
        ], $ip);

        app(PortalNotificationService::class)->notify(
            $tutor,
            \App\Models\TutorNotification::CATEGORY_APPOINTMENT,
            'Agendamento confirmado no sistema',
            "Atendimento de {$pet->name} agendado para " . Carbon::parse($date)->format('d/m/Y') . " às {$time}.",
            [
                'pet_id' => $pet->id,
                'action_url' => route('portal.appointments.show', $appointment->id),
                'action_label' => 'Ver agendamento',
                'idempotency_key' => "appt_booked:{$appointment->id}",
            ]
        );

        return $appointment;
    }

    public function confirm(Tutor $tutor, Appointment $appointment, ?string $ip = null): Appointment
    {
        if (!$appointment->canBeConfirmedByTutor()) {
            throw ValidationException::withMessages([
                'status' => 'Este agendamento não pode ser confirmado no momento.',
            ]);
        }

        $appointment->forceFill([
            'status' => 'confirmed',
            'portal_confirmed_at' => now(),
        ])->save();

        $this->audit->log('portal_appointment_confirmed', $tutor, [
            'appointment_id' => $appointment->id,
            'pet_id' => $appointment->pet_id,
        ], $ip);

        return $appointment->fresh();
    }

    public function reschedule(Tutor $tutor, Appointment $appointment, array $data, ?string $ip = null): Appointment
    {
        if (!$appointment->canBeModifiedByTutor()) {
            $hours = $this->minCancelHours();
            throw ValidationException::withMessages([
                'date' => "Reagendamentos pelo portal devem ser solicitados com pelo menos {$hours} hora(s) de antecedência.",
            ]);
        }

        $date = (string) $data['date'];
        $time = (string) $data['time'];
        $vetId = (int) ($data['vet_id'] ?? $appointment->vet_id);
        $branchId = (int) ($data['branch_id'] ?? $appointment->branch_id);
        $duration = $appointment->duration ?? $this->defaultDuration();

        $this->validateBookingWindow($date, $time);

        $oldDate = $appointment->date?->toDateString();
        $oldTime = $appointment->time?->format('H:i');

        $lockKey = "slot-booking:vet:{$vetId}:{$date}";
        try {
            Cache::lock($lockKey, 15)->block(8, function () use ($appointment, $vetId, $branchId, $date, $time, $duration) {
                DB::transaction(function () use ($appointment, $vetId, $branchId, $date, $time, $duration) {
                    $this->acquireVetDbWriteLock($vetId);

                    if (!$this->availability->isSlotAvailable($vetId, $date, $time, $duration, $branchId, $this->minLeadMinutes(), $appointment->id)) {
                        throw ValidationException::withMessages([
                            'time' => 'O novo horário selecionado não está disponível. Escolha outro horário.',
                        ]);
                    }

                    if ($this->hasOverlap($vetId, $date, $time, $duration, $appointment->id)) {
                        throw ValidationException::withMessages([
                            'time' => 'O novo horário acabou de ser ocupado. Escolha outro horário.',
                        ]);
                    }

                    $updateData = [
                        'vet_id' => $vetId,
                        'branch_id' => $branchId,
                        'date' => $date,
                        'time' => $time,
                        'status' => 'scheduled',
                        'portal_confirmed_at' => null,
                        'rescheduled_at' => now(),
                    ];

                    if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                        $updateData['slot_lock_key'] = Appointment::buildSlotLockKey($vetId, $date, $time);
                    }

                    $appointment->forceFill($updateData)->save();
                }, 3);
            });
        } catch (LockTimeoutException $e) {
            throw ValidationException::withMessages([
                'time' => 'Outro atendimento está reservando este horário no momento. Tente novamente em instantes.',
            ]);
        } catch (QueryException $e) {
            if ($this->isSlotUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'time' => 'O novo horário acabou de ser ocupado. Escolha outro horário.',
                ]);
            }
            throw $e;
        }

        $this->audit->log('portal_appointment_rescheduled', $tutor, [
            'appointment_id' => $appointment->id,
            'old_date' => $oldDate,
            'old_time' => $oldTime,
            'new_date' => $date,
            'new_time' => $time,
            'vet_id' => $vetId,
        ], $ip);

        return $appointment->fresh();
    }

    public function cancel(Tutor $tutor, Appointment $appointment, string $reason, ?string $ip = null): Appointment
    {
        if (!$appointment->canBeModifiedByTutor()) {
            $hours = $this->minCancelHours();
            throw ValidationException::withMessages([
                'reason' => "Cancelamentos pelo portal exigem antecedência mínima de {$hours} hora(s). Caso necessário, entre em contato diretamente com a clínica.",
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Informe o motivo do cancelamento.',
            ]);
        }

        $cancelData = [
            'status' => 'cancelled',
            'cancelled_by_tutor_at' => now(),
            'cancellation_reason' => mb_substr($cleanReason, 0, 255),
        ];
        if (Schema::hasColumn('appointments', 'slot_lock_key')) {
            $cancelData['slot_lock_key'] = null;
        }
        $appointment->forceFill($cancelData)->save();

        $this->audit->log('portal_appointment_cancelled', $tutor, [
            'appointment_id' => $appointment->id,
            'pet_id' => $appointment->pet_id,
            'reason' => $appointment->cancellation_reason,
        ], $ip);

        return $appointment->fresh();
    }

    protected function validateBookingWindow(string $date, string $time): void
    {
        $scheduledAt = Carbon::parse($date . ' ' . $time);
        $minAllowed = now()->addMinutes($this->minLeadMinutes());
        $maxAllowed = today()->addDays($this->maxAdvanceDays())->endOfDay();

        if ($scheduledAt->lte($minAllowed)) {
            $lead = $this->minLeadMinutes();
            throw ValidationException::withMessages([
                'time' => "O agendamento exige antecedência mínima de {$lead} minutos.",
            ]);
        }

        if ($scheduledAt->gt($maxAllowed)) {
            $maxDays = $this->maxAdvanceDays();
            throw ValidationException::withMessages([
                'date' => "Agendamentos pelo portal podem ser realizados com até {$maxDays} dias de antecedência.",
            ]);
        }
    }

    protected function hasOverlap(int $vetId, string $date, string $time, int $duration, ?int $excludeAppointmentId = null): bool
    {
        $slotStart = Carbon::parse($date . ' ' . $time);
        $slotEnd = $slotStart->copy()->addMinutes($duration);

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        $existing = Appointment::withoutBranch()
            ->where('vet_id', $vetId)
            ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
            ->whereIn('status', ['scheduled', 'confirmed', 'in_progress', 'checked_in', 'waiting'])
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->get();

        foreach ($existing as $apt) {
            $aptStart = $apt->scheduled_at;
            if (!$aptStart) {
                continue;
            }
            $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);
            if ($slotStart->lt($aptEnd) && $slotEnd->gt($aptStart)) {
                return true;
            }
        }

        if (Schema::hasTable('online_slot_reservations')) {
            $reservations = OnlineSlotReservation::activeUnexpired()
                ->where(function ($q) use ($vetId) {
                    $q->where('professional_id', $vetId)->orWhereNull('professional_id');
                })
                ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
                ->get();

            foreach ($reservations as $res) {
                $resStart = Carbon::parse($date . ' ' . substr((string) $res->start_time, 0, 5));
                $resEnd = Carbon::parse($date . ' ' . substr((string) $res->end_time, 0, 5));
                if ($slotStart->lt($resEnd) && $slotEnd->gt($resStart)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Adquire trava de escrita no banco de dados para serializar agendamentos/sobreposições concorrentes
     * tanto em SQLite (upgrade imediato para RESERVED write lock) quanto em MySQL/PostgreSQL (FOR UPDATE).
     */
    protected function acquireVetDbWriteLock(int $vetId): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
            DB::table('users')->where('id', $vetId)->update(['updated_at' => DB::raw('updated_at')]);
            return;
        }

        User::whereKey($vetId)->lockForUpdate()->first();
    }

    protected function isSlotUniqueViolation(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'slot_lock_key')
            || str_contains($msg, 'unique constraint')
            || str_contains($msg, 'duplicate entry');
    }
}
