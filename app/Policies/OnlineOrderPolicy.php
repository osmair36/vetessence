<?php

namespace App\Policies;

use App\Models\OnlineOrder;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class OnlineOrderPolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, OnlineOrder $order): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        return (int) $order->tutor_id === (int) $actor->id;
    }

    public function cancel(User|Tutor $actor, OnlineOrder $order): bool
    {
        if (!$this->view($actor, $order)) {
            return false;
        }

        if ($actor instanceof Tutor) {
            return in_array($order->status, [
                OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW,
                OnlineOrder::STATUS_AWAITING_PAYMENT,
            ], true);
        }

        return true;
    }
}
