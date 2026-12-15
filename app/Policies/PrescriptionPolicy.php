<?php

namespace App\Policies;

use App\Models\Prescription;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PrescriptionPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, Prescription $prescription): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        if ($prescription->shared_with_tutor === false) {
            return false;
        }

        $petId = $prescription->pet_id ?: $prescription->medicalRecord?->pet_id;
        if ($petId) {
            return $actor->pets()->where('pets.id', $petId)->exists();
        }

        return $prescription->tutor_id !== null && (int) $prescription->tutor_id === (int) $actor->id;
    }
}
