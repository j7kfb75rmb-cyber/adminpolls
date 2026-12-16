<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AdminLoginService
{
    public function __construct(private readonly LoginThrottle $throttle)
    {
    }

    /**
     * @throws ValidationException при неверных данных или блокировке
     */
    public function attempt(string $login, string $password, string $ip): void
    {
        $key = $this->throttle->key($login, $ip);

        $this->failIfLocked($key);

        if (! Auth::attempt(['login' => $login, 'password' => $password])) {
            $this->throttle->hit($key);
            $this->failIfLocked($key);   // 5-я неудача сразу показывает таймер

            throw ValidationException::withMessages([
                'login' => 'Неверный логин или пароль.',
            ]);
        }

        $this->throttle->clear($key);
    }

    private function failIfLocked(string $key): void
    {
        $seconds = $this->throttle->secondsLeft($key);

        if ($seconds > 0) {
            throw ValidationException::withMessages([
                'login' => "Слишком много неудачных попыток. Повторите через {$seconds} сек.",
            ]);
        }
    }
}
