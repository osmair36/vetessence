<?php

namespace App\Policies;

use App\Models\PetExamResult;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PetExamResultPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole(['super-admin', 'admin'])) {
            return true;
        }
        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('exam-results.view');
    }

    public function view(User $user, PetExamResult $examResult): bool
    {
        return $user->hasPermissionTo('exam-results.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('exam-results.create');
    }

    public function update(User $user, PetExamResult $examResult): bool
    {
        return $user->hasPermissionTo('exam-results.edit');
    }

    public function delete(User $user, PetExamResult $examResult): bool
    {
        return $user->hasPermissionTo('exam-results.delete');
    }
}
