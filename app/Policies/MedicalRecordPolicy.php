<?php

namespace App\Policies;

use App\Models\MedicalRecord;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MedicalRecordPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, MedicalRecord $record): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        if (!$record->pet_id) {
            return false;
        }

        if ($record->shared_with_tutor === false) {
            return false;
        }

        return $actor->pets()->where('pets.id', $record->pet_id)->exists();
    }
}
