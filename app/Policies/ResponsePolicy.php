<?php

namespace App\Policies;

use App\Models\User;

class ResponsePolicy extends AdminOnlyPolicy
{
    // пометка «исключённое» — только администратор
    public function exclude(User $user, mixed $response): bool
    {
        return $user->isAdmin();
    }

    // экспорт CSV доступен и аналитику
    public function export(User $user): bool
    {
        return true;
    }
}
