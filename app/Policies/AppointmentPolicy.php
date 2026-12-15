<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AppointmentPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, Appointment $appointment): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        if (!$appointment->pet_id) {
            return false;
        }

        return $actor->pets()->where('pets.id', $appointment->pet_id)->exists();
    }

    public function confirm(User|Tutor $actor, Appointment $appointment): bool
    {
        return $this->view($actor, $appointment);
    }

    public function reschedule(User|Tutor $actor, Appointment $appointment): bool
    {
        return $this->view($actor, $appointment);
    }

    public function cancel(User|Tutor $actor, Appointment $appointment): bool
    {
        return $this->view($actor, $appointment);
    }
}
