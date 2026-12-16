<?php

namespace App\Policies;

use App\Models\User;

/**
 * Базовая политика: просматривать могут оба, изменять — только администратор.
 * Проверка выполняется на сервере, а не скрытием кнопок.
 */
abstract class AdminOnlyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, mixed $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, mixed $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, mixed $model): bool
    {
        return $user->isAdmin();
    }
}
