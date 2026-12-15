<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\OnlineSlotReservation;
use App\Models\Role;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class VetAvailabilityService
{
    public function getAvailableVets(string $date, ?int $branchId = null)
    {
        $vets = User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();

        return $vets->filter(function ($vet) use ($date, $branchId) {
            return $this->hasShiftOnDate($vet->id, $date, $branchId)
                && $this->hasAvailableSlots($vet->id, $date, 30, $branchId);
        })->values();
    }

    public function getSlotsForVet(
        int $vetId,
        string $date,
        int $defaultDuration = 30,
        ?int $branchId = null,
        bool $excludePast = true,
        int $minLeadMinutes = 0,
        ?int $excludeAppointmentId = null
    ) {
        $shifts = $this->getVetShifts($vetId, $date, $branchId);
        if ($shifts->isEmpty()) {
            return [];
        }

        $appointments = $this->getVetAppointments($vetId, $date, $excludeAppointmentId);
        $onlineReservations = $this->getActiveOnlineSlotReservations($vetId, $date);
        $timeOff = $this->getApprovedTimeOff($vetId, $date);

        if ($timeOff) {
            return [];
        }

        $cutoff = now()->addMinutes(max(0, $minLeadMinutes));

        $slots = [];
        foreach ($shifts as $shift) {
            $start = Carbon::parse($shift->work_date->format('Y-m-d') . ' ' . $shift->start_time);
            $end = Carbon::parse($shift->work_date->format('Y-m-d') . ' ' . $shift->end_time);

            while ($start->copy()->addMinutes($defaultDuration)->lte($end)) {
                $slotEnd = $start->copy()->addMinutes($defaultDuration);
                $timeStr = $start->format('H:i');

                if ($excludePast && $start->lte($cutoff)) {
                    $start->addMinutes($defaultDuration);
                    continue;
                }

                $hasConflict = $appointments->contains(function ($apt) use ($start, $slotEnd) {
                    $aptStart = Carbon::parse($apt->date->format('Y-m-d') . ' ' . $apt->time->format('H:i'));
                    $aptDuration = $apt->duration ?? 30;
                    $aptEnd = $aptStart->copy()->addMinutes($aptDuration);
                    return $start->lt($aptEnd) && $slotEnd->gt($aptStart);
                });

                if (!$hasConflict && $onlineReservations->isNotEmpty()) {
                    $hasConflict = $onlineReservations->contains(function ($res) use ($date, $start, $slotEnd) {
                        $resStart = Carbon::parse($date . ' ' . substr((string) $res->start_time, 0, 5));
                        $resEnd = Carbon::parse($date . ' ' . substr((string) $res->end_time, 0, 5));
                        return $start->lt($resEnd) && $slotEnd->gt($resStart);
                    });
                }

                if (!$hasConflict) {
                    $slots[] = [
                        'time' => $timeStr,
                        'label' => $start->format('H:i'),
                        'end_time' => $slotEnd->format('H:i'),
                    ];
                }

                $start->addMinutes($defaultDuration);
            }
        }

        return $slots;
    }

    public function hasShiftOnDate(int $vetId, string $date, ?int $branchId = null): bool
    {
        $query = StaffSchedule::where('user_id', $vetId)
            ->whereDate('work_date', $date)
            ->where('is_vet_shift', true);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($query->exists()) {
            return true;
        }

        // Fallback seguro quando Escalas estão desativadas e não há turnos cadastrados:
        // considera expediente padrão (segunda a sábado) sem folga aprovada.
        if (!feature_enabled('staff_schedules') && !Carbon::parse($date)->isSunday()) {
            return !$this->getApprovedTimeOff($vetId, $date);
        }

        return false;
    }

    public function hasAvailableSlots(int $vetId, string $date, int $defaultDuration = 30, ?int $branchId = null): bool
    {
        return !empty($this->getSlotsForVet($vetId, $date, $defaultDuration, $branchId));
    }

    public function isSlotAvailable(
        int $vetId,
        string $date,
        string $time,
        int $duration = 30,
        ?int $branchId = null,
        int $minLeadMinutes = 0,
        ?int $excludeAppointmentId = null
    ): bool {
        $slots = $this->getSlotsForVet($vetId, $date, $duration, $branchId, true, $minLeadMinutes, $excludeAppointmentId);
        return collect($slots)->contains('time', $time);
    }

    protected function getVetShifts(int $vetId, string $date, ?int $branchId = null)
    {
        $query = StaffSchedule::where('user_id', $vetId)
            ->whereDate('work_date', $date)
            ->where('is_vet_shift', true);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $shifts = $query->orderBy('start_time')->get();

        if ($shifts->isEmpty() && !feature_enabled('staff_schedules') && !Carbon::parse($date)->isSunday()) {
            // Se o profissional tem turno explícito em OUTRA filial nesta data, não inventa turno padrão aqui
            if ($branchId && StaffSchedule::where('user_id', $vetId)->whereDate('work_date', $date)->where('is_vet_shift', true)->exists()) {
                return collect();
            }

            return collect([(object) [
                'work_date' => Carbon::parse($date),
                'start_time' => '08:00',
                'end_time' => '18:00',
            ]]);
        }

        return $shifts;
    }

    protected function getVetAppointments(int $vetId, string $date, ?int $excludeAppointmentId = null)
    {
        return Appointment::withoutGlobalScopes()
            ->where('vet_id', $vetId)
            ->whereDate('date', $date)
            ->whereIn('status', ['scheduled', 'confirmed', 'in_progress', 'checked_in', 'waiting'])
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->get();
    }

    protected function getActiveOnlineSlotReservations(int $vetId, string $date)
    {
        if (!Schema::hasTable('online_slot_reservations')) {
            return collect();
        }

        return OnlineSlotReservation::activeUnexpired()
            ->where('professional_id', $vetId)
            ->whereDate('date', $date)
            ->get();
    }

    protected function getApprovedTimeOff(int $vetId, string $date)
    {
        return StaffTimeOff::where('user_id', $vetId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }

    public function getVetShiftsForPeriod(int $vetId, string $startDate, string $endDate)
    {
        return StaffSchedule::where('user_id', $vetId)
            ->where('is_vet_shift', true)
            ->whereBetween('work_date', [$startDate, $endDate])
            ->orderBy('work_date')
            ->orderBy('start_time')
            ->get();
    }
}
