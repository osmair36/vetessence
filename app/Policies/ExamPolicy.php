<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ExamPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, Exam $exam): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        if ($exam->shared_with_tutor !== true || !$exam->pet_id) {
            return false;
        }

        return $actor->pets()->where('pets.id', $exam->pet_id)->exists();
    }
}
