<?php

namespace App\Policies;

use App\Models\User;

class PollPolicy extends AdminOnlyPolicy
{
    public function copy(User $user, mixed $poll): bool
    {
        return $user->isAdmin();
    }

    public function changeStatus(User $user, mixed $poll): bool
    {
        return $user->isAdmin();
    }
}
