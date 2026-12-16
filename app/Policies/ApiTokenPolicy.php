<?php

namespace App\Policies;

use App\Models\User;

class ApiTokenPolicy extends AdminOnlyPolicy
{
    // страница «API-токены» целиком только для администратора
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, mixed $model): bool
    {
        return $user->isAdmin();
    }
}
