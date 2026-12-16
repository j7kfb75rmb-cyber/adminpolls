<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/** N неудачных попыток → блокировка на заданное время (отсчёт от последней неудачи). */
class AttemptLimiter
{
    public function secondsLeft(string $key): int
    {
        $until = Cache::get("attempts:lock:$key");

        return $until ? max(0, (int) $until - now()->timestamp) : 0;
    }

    public function hit(string $key, int $max, int $lockSeconds): void
    {
        Cache::add("attempts:count:$key", 0, 3600);

        if (Cache::increment("attempts:count:$key") >= $max) {
            Cache::put("attempts:lock:$key", now()->timestamp + $lockSeconds, $lockSeconds);
            Cache::forget("attempts:count:$key");
        }
    }

    public function clear(string $key): void
    {
        Cache::forget("attempts:count:$key");
        Cache::forget("attempts:lock:$key");
    }
}