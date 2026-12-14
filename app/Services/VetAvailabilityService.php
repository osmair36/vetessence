<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Role;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use Carbon\Carbon;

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

    public function getSlotsForVet(int $vetId, string $date, int $defaultDuration = 30, ?int $branchId = null, bool $excludePast = true)
    {
        $shifts = $this->getVetShifts($vetId, $date, $branchId);
        if ($shifts->isEmpty()) {
            return [];
        }

        $appointments = $this->getVetAppointments($vetId, $date);
        $timeOff = $this->getApprovedTimeOff($vetId, $date);

        if ($timeOff) {
            return [];
        }

        $isToday = Carbon::parse($date)->isToday();
        $now = now();

        $slots = [];
        foreach ($shifts as $shift) {
            $start = Carbon::parse($shift->work_date->format('Y-m-d') . ' ' . $shift->start_time);
            $end = Carbon::parse($shift->work_date->format('Y-m-d') . ' ' . $shift->end_time);

            while ($start->copy()->addMinutes($defaultDuration)->lte($end)) {
                $slotEnd = $start->copy()->addMinutes($defaultDuration);
                $timeStr = $start->format('H:i');

                if ($excludePast && $isToday && $start->lte($now)) {
                    $start->addMinutes($defaultDuration);
                    continue;
                }

                $hasConflict = $appointments->contains(function ($apt) use ($start, $slotEnd) {
                    $aptStart = Carbon::parse($apt->date->format('Y-m-d') . ' ' . $apt->time->format('H:i'));
                    $aptDuration = $apt->duration ?? 30;
                    $aptEnd = $aptStart->copy()->addMinutes($aptDuration);
                    return $start->lt($aptEnd) && $slotEnd->gt($aptStart);
                });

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

    public function isSlotAvailable(int $vetId, string $date, string $time, int $duration = 30, ?int $branchId = null): bool
    {
        $slots = $this->getSlotsForVet($vetId, $date, $duration, $branchId);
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

    protected function getVetAppointments(int $vetId, string $date)
    {
        return Appointment::where('vet_id', $vetId)
            ->whereDate('date', $date)
            ->whereIn('status', ['scheduled', 'confirmed', 'in_progress', 'checked_in', 'waiting'])
            ->get();
    }

    protected function getApprovedTimeOff(int $vetId, string $date)
    {
        return StaffTimeOff::where('user_id', $vetId)
            ->where('status', 'approved')
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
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
