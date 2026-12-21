<?php

namespace App\Policies;

use App\Models\PetExamResult;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PetExamResultPolicy
{
    use HandlesAuthorization;

    public function before(User|Tutor $user, string $ability): ?bool
    {
        if ($user instanceof User && $user->hasRole(['super-admin', 'admin'])) {
            return true;
        }
        return null;
    }

    public function viewAny(User|Tutor $user): bool
    {
        if ($user instanceof Tutor) {
            return true;
        }
        return $user->hasPermissionTo('exam-results.view');
    }

    public function view(User|Tutor $user, PetExamResult $examResult): bool
    {
        if ($user instanceof Tutor) {
            if ($examResult->trashed() || $examResult->shared_with_tutor !== true) {
                return false;
            }
            return $user->pets()->where('pets.id', $examResult->pet_id)->exists();
        }

        return $user->hasPermissionTo('exam-results.view');
    }

    public function create(User|Tutor $user): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.create');
    }

    public function update(User|Tutor $user, PetExamResult $examResult): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.edit');
    }

    public function delete(User|Tutor $user, PetExamResult $examResult): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.delete');
    }
}
