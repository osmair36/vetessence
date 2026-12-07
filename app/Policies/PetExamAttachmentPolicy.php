<?php

namespace App\Policies;

use App\Models\PetExamAttachment;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PetExamAttachmentPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole(['super-admin', 'admin'])) {
            return true;
        }
        return null;
    }

    public function view(User $user, PetExamAttachment $attachment): bool
    {
        return $user->hasPermissionTo('exam-results.view');
    }

    public function download(User $user, PetExamAttachment $attachment): bool
    {
        return $user->hasPermissionTo('exam-results.download');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('exam-results.create');
    }

    public function replace(User $user, PetExamAttachment $attachment): bool
    {
        return $user->hasPermissionTo('exam-results.replace');
    }

    public function delete(User $user, PetExamAttachment $attachment): bool
    {
        return $user->hasPermissionTo('exam-results.delete');
    }
}
