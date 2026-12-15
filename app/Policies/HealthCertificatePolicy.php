<?php

namespace App\Policies;

use App\Models\HealthCertificate;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class HealthCertificatePolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, HealthCertificate $certificate): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        if ($certificate->status !== 'issued') {
            return false;
        }

        if ($certificate->shared_with_tutor === false) {
            return false;
        }

        if (!$certificate->pet_id) {
            return false;
        }

        return $actor->pets()->where('pets.id', $certificate->pet_id)->exists();
    }
}
