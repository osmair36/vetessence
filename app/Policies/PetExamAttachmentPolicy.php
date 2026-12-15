<?php

namespace App\Policies;

use App\Models\PetExamAttachment;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PetExamAttachmentPolicy
{
    use HandlesAuthorization;

    public function before(User|Tutor $user, string $ability): ?bool
    {
        if ($user instanceof User && $user->hasRole(['super-admin', 'admin'])) {
            return true;
        }
        return null;
    }

    public function view(User|Tutor $user, PetExamAttachment $attachment): bool
    {
        if ($user instanceof Tutor) {
            return $this->tutorCanAccessAttachment($user, $attachment);
        }
        return $user->hasPermissionTo('exam-results.view');
    }

    public function download(User|Tutor $user, PetExamAttachment $attachment): bool
    {
        if ($user instanceof Tutor) {
            return $this->tutorCanAccessAttachment($user, $attachment);
        }
        return $user->hasPermissionTo('exam-results.download');
    }

    public function create(User|Tutor $user): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.create');
    }

    public function replace(User|Tutor $user, PetExamAttachment $attachment): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.replace');
    }

    public function delete(User|Tutor $user, PetExamAttachment $attachment): bool
    {
        if ($user instanceof Tutor) {
            return false;
        }
        return $user->hasPermissionTo('exam-results.delete');
    }

    protected function tutorCanAccessAttachment(Tutor $tutor, PetExamAttachment $attachment): bool
    {
        if (!$attachment->is_current) {
            return false;
        }

        $result = $attachment->examResult()->withoutGlobalScopes()->first();
        if (!$result || $result->shared_with_tutor !== true) {
            return false;
        }

        return $tutor->pets()->where('pets.id', $result->pet_id)->exists();
    }
}
