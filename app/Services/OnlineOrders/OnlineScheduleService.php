<?php

namespace App\Services\OnlineOrders;

use App\Models\Appointment;
use App\Models\OnlineSlotReservation;
use App\Models\Service;
use App\Models\User;
use App\Services\VetAvailabilityService;
use Carbon\Carbon;

class OnlineScheduleService
{
    public function __construct(
        private readonly VetAvailabilityService $vetAvailability,
        private readonly OnlineOrderConfigService $config,
    ) {}

    /**
     * Classifica o serviço em 'grooming' (banho/tosa/estética) ou 'vet' (clínico).
     */
    public function classifyResourceType(Service $service): string
    {
        $haystack = mb_strtolower(
            trim(($service->name ?? '') . ' ' . ($service->category?->name ?? ''))
        );

        foreach (['banho', 'tosa', 'estétic', 'estetic', 'hidrata', 'desembolo', 'unha'] as $kw) {
            if (str_contains($haystack, $kw)) {
                return 'grooming';
            }
        }

        return 'vet';
    }

    /**
     * Retorna horários disponíveis para um serviço em uma data e unidade.
     * Reutiliza VetAvailabilityService para serviços clínicos e agenda existente (Appointment + OnlineSlotReservation).
     *
     * @return array<int, array{time:string, end_time:string, professional_id:?int, professional_name:?string, resource_type:string}>
     */
    public function getAvailableSlots(Service $service, int $branchId, string $date): array
    {
        $parsedDate = Carbon::parse($date)->startOfDay();
        if ($parsedDate->lt(now()->startOfDay())) {
            return [];
        }

        $dateStr = $parsedDate->format('Y-m-d');
        $duration = max(15, (int) ($service->duration ?: 30));
        $resourceType = $this->classifyResourceType($service);

        if ($resourceType === 'vet') {
            $vetSlots = $this->getVetServiceSlots($branchId, $dateStr, $duration);
            if (!empty($vetSlots)) {
                return $vetSlots;
            }
        }

        return $this->getCapacityBasedSlots($branchId, $dateStr, $duration, $resourceType);
    }

    /**
     * Validação atômica de disponibilidade para uso dentro de DB::transaction ao reservar horário.
     *
     * @return array{available:bool, professional_id:?int, end_time:string, resource_type:string, reason?:string}
     */
    public function checkSlotAvailability(
        Service $service,
        int $branchId,
        string $date,
        string $startTime,
        ?int $preferredProfessionalId = null
    ): array {
        $slots = $this->getAvailableSlots($service, $branchId, $date);
        $normalizedTime = substr($startTime, 0, 5);
        $duration = max(15, (int) ($service->duration ?: 30));
        $endTime = Carbon::parse("{$date} {$normalizedTime}")->addMinutes($duration)->format('H:i');
        $resourceType = $this->classifyResourceType($service);

        foreach ($slots as $slot) {
            if ($slot['time'] !== $normalizedTime) {
                continue;
            }
            if ($preferredProfessionalId && $slot['professional_id'] && $slot['professional_id'] !== $preferredProfessionalId) {
                continue;
            }

            return [
                'available' => true,
                'professional_id' => $slot['professional_id'],
                'end_time' => $slot['end_time'],
                'resource_type' => $slot['resource_type'],
            ];
        }

        return [
            'available' => false,
            'professional_id' => $preferredProfessionalId,
            'end_time' => $endTime,
            'resource_type' => $resourceType,
            'reason' => "O horário {$normalizedTime} em " . Carbon::parse($date)->format('d/m/Y') . ' não está mais disponível.',
        ];
    }

    private function getVetServiceSlots(int $branchId, string $date, int $duration): array
    {
        $vets = User::where('is_active', true)
            ->where(function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            })
            ->where(function ($q) {
                $q->where('is_veterinarian', true)
                    ->orWhereHas('role', fn ($r) => $r->whereIn('slug', ['veterinario', 'vet', 'admin', 'super-admin']));
            })
            ->orderBy('name')
            ->get();

        if ($vets->isEmpty()) {
            return [];
        }

        $activeReservations = OnlineSlotReservation::where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->activeUnexpired()
            ->get();

        $slotsByTime = [];

        foreach ($vets as $vet) {
            $rawSlots = $this->vetAvailability->getSlotsForVet($vet->id, $date, $duration, $branchId);
            foreach ($rawSlots as $slot) {
                if (array_key_exists('available', $slot) && empty($slot['available'])) {
                    continue;
                }

                $startTime = $slot['time'];
                $endTime = Carbon::parse("{$date} {$startTime}")->addMinutes($duration)->format('H:i');

                $hasReservationConflict = $activeReservations->contains(function (OnlineSlotReservation $res) use ($vet, $startTime, $endTime) {
                    if ($res->professional_id !== null && (int) $res->professional_id !== (int) $vet->id) {
                        return false;
                    }

                    return $this->timesOverlap($startTime, $endTime, $res->start_time, $res->end_time);
                });

                if ($hasReservationConflict) {
                    continue;
                }

                if (!isset($slotsByTime[$startTime])) {
                    $slotsByTime[$startTime] = [
                        'time' => $startTime,
                        'end_time' => $endTime,
                        'professional_id' => $vet->id,
                        'professional_name' => $vet->name,
                        'resource_type' => 'vet',
                    ];
                }
            }
        }

        ksort($slotsByTime);

        return array_values($slotsByTime);
    }

    private function getCapacityBasedSlots(int $branchId, string $date, int $duration, string $resourceType): array
    {
        $cfg = $this->config->all();
        $capacity = $resourceType === 'grooming' ? max(1, (int) $cfg['grooming_capacity']) : 1;
        $step = max(15, (int) $cfg['slot_interval_minutes']);

        $start = Carbon::parse("{$date} {$cfg['business_hours_start']}");
        $end = Carbon::parse("{$date} {$cfg['business_hours_end']}");
        $nowCutoff = Carbon::parse($date)->isToday() ? now()->addMinutes(15) : null;

        $existingAppointments = Appointment::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($resourceType === 'grooming', fn ($q) => $q->where('type', 'grooming'))
            ->get();

        $activeReservations = OnlineSlotReservation::where('branch_id', $branchId)
            ->whereDate('date', $date)
            ->where('resource_type', $resourceType)
            ->activeUnexpired()
            ->get();

        $slots = [];
        $cursor = $start->copy();

        while ($cursor->copy()->addMinutes($duration)->lte($end)) {
            if ($nowCutoff && $cursor->lt($nowCutoff)) {
                $cursor->addMinutes($step);
                continue;
            }

            $slotStart = $cursor->format('H:i');
            $slotEnd = $cursor->copy()->addMinutes($duration)->format('H:i');

            $occupiedCount = 0;
            foreach ($existingAppointments as $appt) {
                $apptStart = Carbon::parse($appt->time)->format('H:i');
                $apptDuration = max(15, (int) ($appt->duration ?: 30));
                $apptEnd = Carbon::parse("{$date} {$apptStart}")->addMinutes($apptDuration)->format('H:i');
                if ($this->timesOverlap($slotStart, $slotEnd, $apptStart, $apptEnd)) {
                    $occupiedCount++;
                }
            }

            foreach ($activeReservations as $res) {
                if ($this->timesOverlap($slotStart, $slotEnd, $res->start_time, $res->end_time)) {
                    $occupiedCount++;
                }
            }

            if ($occupiedCount < $capacity) {
                $slots[] = [
                    'time' => $slotStart,
                    'end_time' => $slotEnd,
                    'professional_id' => null,
                    'professional_name' => $resourceType === 'grooming' ? 'Equipe Banho e Tosa' : 'Equipe Clínica',
                    'resource_type' => $resourceType,
                ];
            }

            $cursor->addMinutes($step);
        }

        return $slots;
    }

    private function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $endA > $startB;
    }
}
