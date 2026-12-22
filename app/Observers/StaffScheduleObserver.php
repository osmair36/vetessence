<?php

namespace App\Observers;

use App\Models\Appointment;
use App\Models\StaffSchedule;
use App\Services\VetAvailabilityService;

class StaffScheduleObserver
{
    public function deleted(StaffSchedule $schedule)
    {
        if (!$schedule->is_vet_shift) {
            return;
        }

        $this->cancelFutureAppointments($schedule->user_id, $schedule->work_date);
    }

    public function updated(StaffSchedule $schedule)
    {
        if (!$schedule->is_vet_shift) {
            return;
        }

        $dirty = $schedule->getDirty();
        if (isset($dirty['work_date']) || isset($dirty['start_time']) || isset($dirty['end_time'])) {
            $this->cancelFutureAppointments($schedule->user_id, $schedule->work_date);
        }
    }

    protected function cancelFutureAppointments(int $vetId, string $date)
    {
        $dateStr = substr(trim($date), 0, 10);

        $appointments = Appointment::withoutBranch()
            ->where('vet_id', $vetId)
            ->whereDate('date', $dateStr)
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->get();

        $availability = app(VetAvailabilityService::class);

        foreach ($appointments as $appointment) {
            $stillAvailable = $availability->isSlotAvailable(
                $vetId,
                $appointment->date->toDateString(),
                $appointment->time->format('H:i'),
                $appointment->duration ?? 30,
                $appointment->branch_id,
                0,
                $appointment->id
            );

            if (!$stillAvailable) {
                $cancelPayload = [
                    'status' => 'cancelled',
                    'reason' => ($appointment->reason ? $appointment->reason . ' | ' : '') . 'Cancelado automaticamente: alteração na escala do veterinário.',
                ];
                if (\App\Support\SchemaCache::hasColumn('appointments', 'slot_lock_key')) {
                    $cancelPayload['slot_lock_key'] = null;
                }
                if (\App\Support\SchemaCache::hasColumn('appointments', 'resource_slot_lock_key')) {
                    $cancelPayload['resource_slot_lock_key'] = null;
                }
                $appointment->update($cancelPayload);
            }
        }
    }
}
