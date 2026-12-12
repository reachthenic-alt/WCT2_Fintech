<?php

namespace App\Policies;

use App\Models\Transfer;
use App\Models\User;

class TransferPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Transfer $transfer): bool
    {
        return $transfer->sender_user_id === $user->id
            || $transfer->receiver_user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
