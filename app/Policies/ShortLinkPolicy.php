<?php

namespace App\Policies;

use App\Models\User;

class ShortLinkPolicy extends AdminOnlyPolicy
{
    public function toggle(User $user, mixed $link): bool
    {
        return $user->isAdmin();
    }
}
