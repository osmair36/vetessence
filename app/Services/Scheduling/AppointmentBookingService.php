<?php

namespace App\Services\Scheduling;

use App\Events\AppointmentCompleted;
use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\ClinicResource;
use App\Models\OnlineSlotReservation;
use App\Models\PetShopSubscription;
use App\Models\ResourceBlock;
use App\Models\Service;
use App\Models\User;
use App\Services\Pricing\PricingService;
use App\Support\SchemaCache as Schema;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentBookingService
{
    public const ACTIVE_STATUSES = ['scheduled', 'confirmed', 'checked_in', 'waiting', 'in_progress'];

    public function __construct(
        private readonly PricingService $pricingService
    ) {}

    /**
     * Cria um agendamento com trava real de concorrência para profissional (vet/groomer)
     * e recurso compartilhado (sala/consultório/equipamento), usando o mesmo slot_lock_key do Portal.
     */
    public function book(array $data, ?User $actor = null): Appointment
    {
        $date = substr(trim((string) $data['date']), 0, 10);
        $time = substr(trim((string) $data['time']), 0, 5);
        $duration = max(15, (int) ($data['duration'] ?? 30));
        $type = (string) ($data['type'] ?? 'consulta');
        $vetId = !empty($data['vet_id']) ? (int) $data['vet_id'] : null;
        $groomerId = !empty($data['groomer_id']) ? (int) $data['groomer_id'] : null;
        $resourceId = !empty($data['resource_id']) ? (int) $data['resource_id'] : null;
        $branchId = !empty($data['branch_id']) ? (int) $data['branch_id'] : $actor?->branch_id;
        $isFitIn = (bool) ($data['is_fit_in'] ?? false);
        $fitInReason = isset($data['fit_in_reason']) ? trim((string) $data['fit_in_reason']) : null;

        if ($isFitIn && ($fitInReason === null || $fitInReason === '')) {
            throw ValidationException::withMessages([
                'fit_in_reason' => 'Informe o motivo do encaixe autorizado.',
            ]);
        }

        if ($vetId === null && $type === 'grooming' && $groomerId !== null) {
            // Mantém groomer_id distinto; vet_id permanece null para banho/tosa
        } elseif ($vetId === null && $groomerId === null && $type === 'grooming' && $actor) {
            $groomerId = $actor->id;
        }

        $lockKeys = $this->buildLockKeys($vetId, $groomerId, $resourceId, $date);

        return $this->withLocks($lockKeys, function () use ($data, $actor, $date, $time, $duration, $type, $vetId, $groomerId, $resourceId, $branchId, $isFitIn, $fitInReason) {
            return DB::transaction(function () use ($data, $actor, $date, $time, $duration, $type, $vetId, $groomerId, $resourceId, $branchId, $isFitIn, $fitInReason) {
                $this->acquireDbWriteLocks($vetId, $groomerId, $resourceId);

                // Anti-duplicação para Banho & Tosa do mesmo pet no mesmo dia/horário
                if ($type === 'grooming' && !empty($data['pet_id'])) {
                    $dupGroom = Appointment::withoutBranch()
                        ->where('pet_id', (int) $data['pet_id'])
                        ->where('type', 'grooming')
                        ->whereDate('date', $date)
                        ->where('time', 'like', $time . '%')
                        ->whereIn('status', self::ACTIVE_STATUSES)
                        ->exists();
                    if ($dupGroom) {
                        throw ValidationException::withMessages([
                            'time' => 'Este animal já possui um agendamento de Banho e Tosa neste mesmo dia e horário.',
                        ]);
                    }
                }

                // 1. Validação de conflito do profissional (vet / groomer) — pulada apenas em encaixe autorizado
                if (!$isFitIn) {
                    $this->assertProfessionalAvailable($vetId, $groomerId, $date, $time, $duration);
                }

                // 2. Validação de disponibilidade conjunta do recurso compartilhado
                $resource = null;
                if ($resourceId !== null) {
                    $resource = $this->assertResourceAvailable($resourceId, $branchId, $date, $time, $duration, null, $isFitIn);
                }

                $payload = [
                    'pet_id' => (int) $data['pet_id'],
                    'vet_id' => $vetId,
                    'groomer_id' => $groomerId,
                    'branch_id' => $branchId,
                    'date' => $date,
                    'time' => $time,
                    'duration' => $duration,
                    'type' => $type,
                    'reason' => $data['reason'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'room' => $resource ? $resource->name : ($data['room'] ?? null),
                    'status' => $data['status'] ?? 'scheduled',
                    'created_by' => $data['created_by'] ?? $actor?->id,
                    'is_recurring' => (bool) ($data['is_recurring'] ?? false),
                    'recurrence_rule' => $data['recurrence_rule'] ?? null,
                    'recurrence_end_date' => $data['recurrence_end_date'] ?? null,
                ];

                if (Schema::hasColumn('appointments', 'resource_id')) {
                    $payload['resource_id'] = $resourceId;
                }
                if (Schema::hasColumn('appointments', 'is_fit_in')) {
                    $payload['is_fit_in'] = $isFitIn;
                    $payload['fit_in_reason'] = $isFitIn ? $fitInReason : null;
                }
                if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                    $payload['slot_lock_key'] = $isFitIn
                        ? null
                        : Appointment::buildProfessionalSlotLockKey($vetId, $groomerId, $date, $time);
                }
                if (Schema::hasColumn('appointments', 'resource_slot_lock_key')) {
                    $payload['resource_slot_lock_key'] = ($resource && $resource->capacity === 1 && !$isFitIn)
                        ? Appointment::buildResourceSlotLockKey($resource->id, $date, $time)
                        : null;
                }

                if (Schema::hasColumn('appointments', 'pet_shop_subscription_id') && !empty($data['pet_shop_subscription_id'])) {
                    $sub = PetShopSubscription::find((int) $data['pet_shop_subscription_id']);
                    if ($sub && (int) $sub->pet_id === (int) $data['pet_id'] && $sub->status === 'active') {
                        $usedOrScheduled = Appointment::where('pet_shop_subscription_id', $sub->id)
                            ->where('status', '!=', 'cancelled')
                            ->count();
                        $payload['pet_shop_subscription_id'] = $sub->id;
                        $payload['package_session_number'] = $usedOrScheduled + 1;
                    }
                }

                $appointment = Appointment::create($payload);

                if (!empty($data['services']) && is_array($data['services'])) {
                    $pet = $appointment->pet;
                    foreach ($data['services'] as $serviceId) {
                        $service = Service::find((int) $serviceId);
                        if (!$service) {
                            continue;
                        }
                        $resolvedPrice = !empty($payload['pet_shop_subscription_id'])
                            ? 0.0
                            : $this->pricingService->resolveServicePrice($service, 1.0, [
                                'channel' => PricingService::CHANNEL_INVOICE,
                                'branch_id' => $branchId,
                                'species' => $pet?->species,
                                'size' => $pet?->size,
                            ])['unit_price'];

                        AppointmentService::create([
                            'appointment_id' => $appointment->id,
                            'service_id' => $service->id,
                            'price' => $resolvedPrice,
                            'quantity' => 1,
                        ]);
                    }
                }

                return $appointment->fresh(['pet', 'vet', 'groomer', 'resource', 'services.service']);
            }, 3);
        });
    }

    /**
     * Reagenda ou atualiza profissional/recurso/data/hora de um agendamento existente sob lock.
     */
    public function reschedule(Appointment $appointment, array $data): Appointment
    {
        $date = substr(trim((string) ($data['date'] ?? $appointment->date?->format('Y-m-d'))), 0, 10);
        $time = substr(trim((string) ($data['time'] ?? $appointment->time?->format('H:i'))), 0, 5);
        $duration = max(15, (int) ($data['duration'] ?? $appointment->duration ?? 30));
        $vetId = array_key_exists('vet_id', $data) ? ($data['vet_id'] ? (int) $data['vet_id'] : null) : $appointment->vet_id;
        $groomerId = array_key_exists('groomer_id', $data) ? ($data['groomer_id'] ? (int) $data['groomer_id'] : null) : $appointment->groomer_id;
        $resourceId = array_key_exists('resource_id', $data) ? ($data['resource_id'] ? (int) $data['resource_id'] : null) : $appointment->resource_id;
        $branchId = array_key_exists('branch_id', $data) ? ($data['branch_id'] ? (int) $data['branch_id'] : null) : $appointment->branch_id;
        $newStatus = (string) ($data['status'] ?? $appointment->status);
        $isFitIn = (bool) ($data['is_fit_in'] ?? $appointment->is_fit_in ?? false);

        $isTerminalRelease = in_array($newStatus, ['cancelled', 'no_show'], true);
        $lockKeys = $this->buildLockKeys($vetId, $groomerId, $resourceId, $date);

        $wasCompleted = $newStatus === 'completed' && $appointment->status !== 'completed';

        $updated = $this->withLocks($lockKeys, function () use ($appointment, $data, $date, $time, $duration, $vetId, $groomerId, $resourceId, $branchId, $newStatus, $isFitIn, $isTerminalRelease) {
            return DB::transaction(function () use ($appointment, $data, $date, $time, $duration, $vetId, $groomerId, $resourceId, $branchId, $newStatus, $isFitIn, $isTerminalRelease) {
                $this->acquireDbWriteLocks($vetId, $groomerId, $resourceId);

                $resource = null;
                if (!$isTerminalRelease) {
                    if (!$isFitIn) {
                        $this->assertProfessionalAvailable($vetId, $groomerId, $date, $time, $duration, $appointment->id);
                    }
                    if ($resourceId !== null) {
                        $resource = $this->assertResourceAvailable($resourceId, $branchId, $date, $time, $duration, $appointment->id, $isFitIn);
                    }
                }

                $updatePayload = [
                    'vet_id' => $vetId,
                    'groomer_id' => $groomerId,
                    'branch_id' => $branchId,
                    'date' => $date,
                    'time' => $time,
                    'duration' => $duration,
                    'status' => $newStatus,
                    'rescheduled_at' => now(),
                ];

                foreach (['pet_id', 'type', 'reason', 'notes'] as $optionalField) {
                    if (array_key_exists($optionalField, $data)) {
                        $updatePayload[$optionalField] = $data[$optionalField];
                    }
                }

                if (Schema::hasColumn('appointments', 'resource_id')) {
                    $updatePayload['resource_id'] = $resourceId;
                    if ($resource) {
                        $updatePayload['room'] = $resource->name;
                    }
                }

                if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                    $updatePayload['slot_lock_key'] = ($isTerminalRelease || $isFitIn)
                        ? null
                        : Appointment::buildProfessionalSlotLockKey($vetId, $groomerId, $date, $time);
                }

                if (Schema::hasColumn('appointments', 'resource_slot_lock_key')) {
                    $updatePayload['resource_slot_lock_key'] = ($isTerminalRelease || $isFitIn || !$resource || $resource->capacity !== 1)
                        ? null
                        : Appointment::buildResourceSlotLockKey($resource->id, $date, $time);
                }

                $this->applyStatusTimestamps($appointment, $newStatus, $updatePayload);

                $appointment->forceFill($updatePayload)->save();

                return $appointment->fresh(['pet', 'vet', 'groomer', 'resource']);
            }, 3);
        });

        if ($wasCompleted) {
            event(new AppointmentCompleted($updated));
        }

        return $updated;
    }

    /**
     * Atualiza status operacional gravando timestamps reais (check-in, início, conclusão)
     * e liberando slot_lock_key / resource_slot_lock_key em cancelamento ou no_show.
     */
    public function updateStatus(Appointment $appointment, string $newStatus, ?string $reason = null): Appointment
    {
        $wasCompleted = $newStatus === 'completed' && $appointment->status !== 'completed';
        $isRelease = in_array($newStatus, ['cancelled', 'no_show'], true);

        $payload = ['status' => $newStatus];
        if ($reason !== null && $newStatus === 'cancelled') {
            $payload['cancellation_reason'] = mb_substr(trim($reason), 0, 255);
        }

        if ($isRelease) {
            if (Schema::hasColumn('appointments', 'slot_lock_key')) {
                $payload['slot_lock_key'] = null;
            }
            if (Schema::hasColumn('appointments', 'resource_slot_lock_key')) {
                $payload['resource_slot_lock_key'] = null;
            }
        }

        $this->applyStatusTimestamps($appointment, $newStatus, $payload);

        $appointment->forceFill($payload)->save();

        if ($wasCompleted) {
            event(new AppointmentCompleted($appointment->fresh()));
        }

        return $appointment->fresh();
    }

    private function applyStatusTimestamps(Appointment $appointment, string $newStatus, array &$payload): void
    {
        if (in_array($newStatus, ['checked_in', 'waiting'], true) && Schema::hasColumn('appointments', 'checked_in_at') && !$appointment->checked_in_at) {
            $payload['checked_in_at'] = now();
        }
        if ($newStatus === 'in_progress' && Schema::hasColumn('appointments', 'started_at') && !$appointment->started_at) {
            if (Schema::hasColumn('appointments', 'checked_in_at') && !$appointment->checked_in_at) {
                $payload['checked_in_at'] = now();
            }
            $payload['started_at'] = now();
        }
        if ($newStatus === 'completed' && Schema::hasColumn('appointments', 'completed_at') && !$appointment->completed_at) {
            $payload['completed_at'] = now();
        }
    }

    private function assertProfessionalAvailable(?int $vetId, ?int $groomerId, string $date, string $time, int $duration, ?int $excludeAppointmentId = null): void
    {
        $slotStart = Carbon::parse("{$date} {$time}");
        $slotEnd = $slotStart->copy()->addMinutes($duration);
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        if ($vetId !== null) {
            $existing = Appointment::withoutBranch()
                ->where('vet_id', $vetId)
                ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
                ->get();

            foreach ($existing as $apt) {
                $aptStart = $apt->scheduled_at;
                if (!$aptStart) {
                    continue;
                }
                $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);
                if ($slotStart->lt($aptEnd) && $slotEnd->gt($aptStart)) {
                    throw ValidationException::withMessages([
                        'time' => "Conflito de horário: o veterinário já possui atendimento agendado às {$aptStart->format('H:i')}.",
                    ]);
                }
            }

            if (Schema::hasTable('online_slot_reservations')) {
                $reservations = OnlineSlotReservation::activeUnexpired()
                    ->where('professional_id', $vetId)
                    ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
                    ->get();

                foreach ($reservations as $res) {
                    $resStart = Carbon::parse($date . ' ' . substr((string) $res->start_time, 0, 5));
                    $resEnd = Carbon::parse($date . ' ' . substr((string) $res->end_time, 0, 5));
                    if ($slotStart->lt($resEnd) && $slotEnd->gt($resStart)) {
                        throw ValidationException::withMessages([
                            'time' => 'Conflito de horário: existe uma reserva online ativa para este profissional neste horário.',
                        ]);
                    }
                }
            }
        }

        if ($groomerId !== null) {
            $existingGroom = Appointment::withoutBranch()
                ->where('groomer_id', $groomerId)
                ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
                ->get();

            foreach ($existingGroom as $apt) {
                $aptStart = $apt->scheduled_at;
                if (!$aptStart) {
                    continue;
                }
                $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);
                if ($slotStart->lt($aptEnd) && $slotEnd->gt($aptStart)) {
                    throw ValidationException::withMessages([
                        'time' => "Conflito de horário: o profissional de Banho & Tosa já está alocado às {$aptStart->format('H:i')}.",
                    ]);
                }
            }
        }
    }

    private function assertResourceAvailable(int $resourceId, ?int $branchId, string $date, string $time, int $duration, ?int $excludeAppointmentId = null, bool $isFitIn = false): ClinicResource
    {
        $resource = ClinicResource::findOrFail($resourceId);

        if (!$resource->is_active) {
            throw ValidationException::withMessages([
                'resource_id' => "O recurso \"{$resource->name}\" está inativo.",
            ]);
        }

        if ($branchId !== null && $resource->branch_id !== null && (int) $resource->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'resource_id' => "O recurso \"{$resource->name}\" pertence a outra unidade.",
            ]);
        }

        $slotStart = Carbon::parse("{$date} {$time}");
        $slotEnd = $slotStart->copy()->addMinutes($duration);

        // Bloqueios / manutenção nunca podem ser ignorados (nem em encaixe)
        $hasBlock = ResourceBlock::where('clinic_resource_id', $resource->id)
            ->where('start_at', '<', $slotEnd)
            ->where('end_at', '>', $slotStart)
            ->first();

        if ($hasBlock) {
            throw ValidationException::withMessages([
                'resource_id' => "Recurso \"{$resource->name}\" bloqueado neste horário ({$hasBlock->reason}).",
            ]);
        }

        if ($isFitIn) {
            return $resource;
        }

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $overlapping = Appointment::withoutBranch()
            ->where('resource_id', $resource->id)
            ->when($isSqlite, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->where('date', $date))
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->get()
            ->filter(function (Appointment $apt) use ($slotStart, $slotEnd) {
                $aptStart = $apt->scheduled_at;
                if (!$aptStart) {
                    return false;
                }
                $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);

                return $slotStart->lt($aptEnd) && $slotEnd->gt($aptStart);
            })
            ->count();

        if ($overlapping >= max(1, (int) $resource->capacity)) {
            throw ValidationException::withMessages([
                'resource_id' => "Conflito de recurso: \"{$resource->name}\" já está ocupado neste horário.",
            ]);
        }

        return $resource;
    }

    private function buildLockKeys(?int $vetId, ?int $groomerId, ?int $resourceId, string $date): array
    {
        $keys = [];
        if ($vetId !== null) {
            $keys[] = "slot-booking:vet:{$vetId}:{$date}";
        }
        if ($groomerId !== null && $groomerId !== $vetId) {
            $keys[] = "slot-booking:groomer:{$groomerId}:{$date}";
        }
        if ($resourceId !== null) {
            $keys[] = "slot-booking:res:{$resourceId}:{$date}";
        }
        sort($keys);

        return $keys;
    }

    private function withLocks(array $keys, callable $callback)
    {
        try {
            if (empty($keys)) {
                return $callback();
            }

            $runner = $callback;
            foreach (array_reverse($keys) as $key) {
                $next = $runner;
                $runner = fn () => Cache::lock($key, 15)->block(8, $next);
            }

            return $runner();
        } catch (LockTimeoutException $e) {
            throw ValidationException::withMessages([
                'time' => 'Outro atendimento está reservando este horário/recurso no momento. Tente novamente em instantes.',
            ]);
        } catch (QueryException $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'slot_lock_key') || str_contains($msg, 'resource_slot_lock_key') || str_contains($msg, 'unique constraint') || str_contains($msg, 'duplicate entry')) {
                throw ValidationException::withMessages([
                    'time' => 'Este horário ou recurso acabou de ser reservado por outro operador. Escolha outro horário.',
                ]);
            }
            throw $e;
        }
    }

    private function acquireDbWriteLocks(?int $vetId, ?int $groomerId, ?int $resourceId): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
            if ($vetId) {
                DB::table('users')->where('id', $vetId)->update(['updated_at' => DB::raw('updated_at')]);
            }
            if ($resourceId) {
                DB::table('clinic_resources')->where('id', $resourceId)->update(['updated_at' => DB::raw('updated_at')]);
            }
            return;
        }

        $userIds = array_values(array_unique(array_filter([$vetId, $groomerId])));
        sort($userIds);
        foreach ($userIds as $uid) {
            User::whereKey($uid)->lockForUpdate()->first();
        }
        if ($resourceId) {
            ClinicResource::whereKey($resourceId)->lockForUpdate()->first();
        }
    }
}
