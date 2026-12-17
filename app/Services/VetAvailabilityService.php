<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\OnlineSlotReservation;
use App\Models\Role;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use App\Support\SchemaCache as Schema;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class VetAvailabilityService
{
    public function getAvailableVets(string $date, ?int $branchId = null, int $duration = 30, int $minLeadMinutes = 0)
    {
        $vets = User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();

        return $vets->filter(function ($vet) use ($date, $branchId, $duration, $minLeadMinutes) {
            return $this->hasShiftOnDate($vet->id, $date, $branchId)
                && !empty($this->getSlotsForVet($vet->id, $date, $duration, $branchId, true, $minLeadMinutes));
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
        $onlineReservations = $this->getActiveOnlineSlotReservations($vetId, $date, $branchId);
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
        $shifts = $this->getVetShifts($vetId, $date, $branchId);
        if ($shifts->isEmpty() || $this->getApprovedTimeOff($vetId, $date)) {
            return false;
        }

        $normalizedTime = substr(trim($time), 0, 5);
        $slotStart = Carbon::parse($date . ' ' . $normalizedTime);
        $slotEnd = $slotStart->copy()->addMinutes(max(1, $duration));
        $cutoff = now()->addMinutes(max(0, $minLeadMinutes));

        if ($slotStart->lte($cutoff)) {
            return false;
        }

        $insideShift = $shifts->contains(function ($shift) use ($slotStart, $slotEnd) {
            $shiftDate = $shift->work_date instanceof \Carbon\CarbonInterface
                ? $shift->work_date->format('Y-m-d')
                : substr((string) $shift->work_date, 0, 10);
            $shiftStart = Carbon::parse($shiftDate . ' ' . $shift->start_time);
            $shiftEnd = Carbon::parse($shiftDate . ' ' . $shift->end_time);

            return $slotStart->gte($shiftStart) && $slotEnd->lte($shiftEnd);
        });

        if (!$insideShift) {
            return false;
        }

        $appointments = $this->getVetAppointments($vetId, $date, $excludeAppointmentId);
        foreach ($appointments as $apt) {
            $aptStart = Carbon::parse($apt->date->format('Y-m-d') . ' ' . $apt->time->format('H:i'));
            $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);
            if ($slotStart->lt($aptEnd) && $slotEnd->gt($aptStart)) {
                return false;
            }
        }

        $onlineReservations = $this->getActiveOnlineSlotReservations($vetId, $date, $branchId);
        foreach ($onlineReservations as $res) {
            $resStart = Carbon::parse($date . ' ' . substr((string) $res->start_time, 0, 5));
            $resEnd = Carbon::parse($date . ' ' . substr((string) $res->end_time, 0, 5));
            if ($slotStart->lt($resEnd) && $slotEnd->gt($resStart)) {
                return false;
            }
        }

        return true;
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
        return Appointment::withoutBranch()
            ->where('vet_id', $vetId)
            ->whereDate('date', $date)
            ->whereIn('status', ['scheduled', 'confirmed', 'in_progress', 'checked_in', 'waiting'])
            ->when($excludeAppointmentId !== null, fn ($q) => $q->where('id', '!=', $excludeAppointmentId))
            ->get();
    }

    protected function getActiveOnlineSlotReservations(int $vetId, string $date, ?int $branchId = null)
    {
        if (!Schema::hasTable('online_slot_reservations')) {
            return collect();
        }

        return OnlineSlotReservation::activeUnexpired()
            ->where(function ($q) use ($vetId, $branchId) {
                $q->where('professional_id', $vetId);
                if ($branchId) {
                    $q->orWhere(fn ($sub) => $sub->whereNull('professional_id')->where('branch_id', $branchId));
                }
            })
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

    /**
     * Calcula datas com horários livres em lote (4 consultas fixas no período em vez de 5×N dias).
     *
     * @return array<int, array{date: string, label: string, day_name: string, slots_count: int}>
     */
    public function getAvailableDatesForVet(
        int $vetId,
        string $startDate,
        string $endDate,
        int $duration = 30,
        int $minLeadMinutes = 0
    ): array {
        $shifts = $this->getVetShiftsForPeriod($vetId, $startDate, $endDate);
        if ($shifts->isEmpty()) {
            return [];
        }

        $endExclusive = Carbon::parse($endDate)->addDay()->toDateString();

        $appointmentsByDate = Appointment::withoutBranch()
            ->where('vet_id', $vetId)
            ->where('date', '>=', $startDate)
            ->where('date', '<', $endExclusive)
            ->whereIn('status', ['scheduled', 'confirmed', 'in_progress', 'checked_in', 'waiting'])
            ->get()
            ->groupBy(fn ($apt) => $apt->date->format('Y-m-d'));

        $reservationsByDate = Schema::hasTable('online_slot_reservations')
            ? OnlineSlotReservation::activeUnexpired()
                ->where(fn ($q) => $q->where('professional_id', $vetId)->orWhereNull('professional_id'))
                ->where('date', '>=', $startDate)
                ->where('date', '<', $endExclusive)
                ->get()
                ->groupBy(fn ($res) => $res->date instanceof \Carbon\CarbonInterface ? $res->date->format('Y-m-d') : substr((string) $res->date, 0, 10))
            : collect();

        $timeOffs = StaffTimeOff::where('user_id', $vetId)
            ->where('status', 'approved')
            ->where('start_date', '<', $endExclusive)
            ->where('end_date', '>=', $startDate)
            ->get();

        $cutoff = now()->addMinutes(max(0, $minLeadMinutes));
        $shiftsByDate = $shifts->groupBy(fn ($s) => $s->work_date->format('Y-m-d'));
        $results = [];

        foreach ($shiftsByDate as $dateStr => $dayShifts) {
            $hasTimeOff = $timeOffs->contains(function ($off) use ($dateStr) {
                $s = $off->start_date instanceof \Carbon\CarbonInterface ? $off->start_date->format('Y-m-d') : substr((string) $off->start_date, 0, 10);
                $e = $off->end_date instanceof \Carbon\CarbonInterface ? $off->end_date->format('Y-m-d') : substr((string) $off->end_date, 0, 10);

                return $dateStr >= $s && $dateStr <= $e;
            });

            if ($hasTimeOff) {
                continue;
            }

            $dayAppointments = $appointmentsByDate->get($dateStr, collect());
            $dayReservations = $reservationsByDate->get($dateStr, collect());
            $slotsCount = 0;

            foreach ($dayShifts as $shift) {
                $start = Carbon::parse($dateStr . ' ' . $shift->start_time);
                $end = Carbon::parse($dateStr . ' ' . $shift->end_time);

                while ($start->copy()->addMinutes($duration)->lte($end)) {
                    $slotEnd = $start->copy()->addMinutes($duration);
                    if ($start->lte($cutoff)) {
                        $start->addMinutes($duration);
                        continue;
                    }

                    $hasConflict = $dayAppointments->contains(function ($apt) use ($start, $slotEnd) {
                        $aptStart = Carbon::parse($apt->date->format('Y-m-d') . ' ' . $apt->time->format('H:i'));
                        $aptEnd = $aptStart->copy()->addMinutes($apt->duration ?? 30);

                        return $start->lt($aptEnd) && $slotEnd->gt($aptStart);
                    });

                    if (!$hasConflict && $dayReservations->isNotEmpty()) {
                        $hasConflict = $dayReservations->contains(function ($res) use ($dateStr, $start, $slotEnd) {
                            $resStart = Carbon::parse($dateStr . ' ' . substr((string) $res->start_time, 0, 5));
                            $resEnd = Carbon::parse($dateStr . ' ' . substr((string) $res->end_time, 0, 5));

                            return $start->lt($resEnd) && $slotEnd->gt($resStart);
                        });
                    }

                    if (!$hasConflict) {
                        $slotsCount++;
                    }

                    $start->addMinutes($duration);
                }
            }

            if ($slotsCount > 0) {
                $workDate = $dayShifts->first()->work_date;
                $results[] = [
                    'date' => $dateStr,
                    'label' => $workDate->format('d/m/Y'),
                    'day_name' => $workDate->translatedFormat('l'),
                    'slots_count' => $slotsCount,
                ];
            }
        }

        return $results;
    }
}
