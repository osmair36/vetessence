<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class InvoicePolicy
{
    use HandlesAuthorization;

    public function view(User|Tutor $actor, Invoice $invoice): bool
    {
        if ($actor instanceof User) {
            return true;
        }

        return (int) $invoice->tutor_id === (int) $actor->id;
    }
}
