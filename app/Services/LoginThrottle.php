<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * 5 неудачных попыток для пары «логин + IP» → блокировка на 60 секунд.
 * Блокировка отсчитывается от момента 5-й неудачи (а не от первой),
 * успешный вход сбрасывает счётчик.
 */
class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 60;
    private const ATTEMPTS_TTL = 900;

    public function key(string $login, string $ip): string
    {
        // нижний регистр: «Admin» и «admin» — один и тот же логин для MySQL
        return sha1(mb_strtolower(trim($login)).'|'.$ip);
    }

    public function secondsLeft(string $key): int
    {
        $until = Cache::get($this->lockKey($key));

        return $until ? max(0, (int) $until - now()->timestamp) : 0;
    }

    public function hit(string $key): void
    {
        Cache::add($this->attemptsKey($key), 0, self::ATTEMPTS_TTL);

        if (Cache::increment($this->attemptsKey($key)) >= self::MAX_ATTEMPTS) {
            Cache::put(
                $this->lockKey($key),
                now()->timestamp + self::LOCK_SECONDS,
                self::LOCK_SECONDS
            );
            Cache::forget($this->attemptsKey($key));
        }
    }

    public function clear(string $key): void
    {
        Cache::forget($this->attemptsKey($key));
        Cache::forget($this->lockKey($key));
    }

    private function attemptsKey(string $key): string
    {
        return "login:attempts:$key";
    }

    private function lockKey(string $key): string
    {
        return "login:lock:$key";
    }
}
