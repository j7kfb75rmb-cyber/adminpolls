<?php

namespace App\Services;

use App\Models\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LinkPasswordGate
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 600;   // 10 минут

    public function __construct(private readonly AttemptLimiter $limiter)
    {
    }

    public function isUnlocked(Request $request, ShortLink $link): bool
    {
        return in_array($link->id, $request->session()->get('unlocked_links', []), true);
    }

    /** @throws ValidationException неверный пароль или блокировка по IP */
    public function attempt(Request $request, ShortLink $link, string $password): void
    {
        $key = "linkpw:{$link->id}:{$request->ip()}";

        if (($seconds = $this->limiter->secondsLeft($key)) > 0) {
            $minutes = (int) ceil($seconds / 60);

            throw ValidationException::withMessages([
                'link_password' => "Слишком много неверных попыток. Повторите через {$minutes} мин.",
            ]);
        }

        if (! Hash::check($password, (string) $link->password_hash)) {
            $this->limiter->hit($key, self::MAX_ATTEMPTS, self::LOCK_SECONDS);

            throw ValidationException::withMessages(['link_password' => 'Неверный пароль.']);
        }

        $this->limiter->clear($key);
        $request->session()->push('unlocked_links', $link->id);
    }
}