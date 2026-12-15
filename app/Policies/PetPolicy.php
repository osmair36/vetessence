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

    public function update(User|Tutor $actor, Pet $pet): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        $link = $pet->tutors()->where('tutors.id', $actor->id)->first();
        if (!$link) {
            return false;
        }

        if ((bool) ($link->pivot->is_primary ?? false)) {
            return true;
        }

        return (bool) ($link->pivot->can_edit ?? false);
    }

    public function deactivate(User|Tutor $actor, Pet $pet): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        return $pet->tutors()
            ->where('tutors.id', $actor->id)
            ->wherePivot('is_primary', true)
            ->exists();
    }
}
