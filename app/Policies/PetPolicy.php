<?php

namespace App\Policies;

use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PetPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, Pet $pet): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        return $pet->tutors()->where('tutors.id', $actor->id)->exists();
    }
}
