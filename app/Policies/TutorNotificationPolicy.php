<?php

namespace App\Policies;

use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TutorNotificationPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, TutorNotification $notification): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        return (int) $notification->tutor_id === (int) $actor->id;
    }

    public function update(User|Tutor $actor, TutorNotification $notification): bool
    {
        return $this->view($actor, $notification);
    }
}
