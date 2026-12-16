<?php

namespace App\Services;

use App\Enums\PollStatus;
use App\Exceptions\PollAccessException;
use App\Models\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class PublicPollService
{
    /** Ищет ссылку и проверяет условия п. 5 строго в порядке таблицы. */
    public function resolve(string $code): ShortLink
    {
        // сравнение кода регистрозависимое (колонка utf8mb4_bin)
        $link = ShortLink::withTrashed()->with('poll')->where('code', $code)->first();

        if ($link === null) {
            throw new PollAccessException(404);
        }

        $this->assertAccessible($link);

        return $link;
    }

    public function assertAccessible(ShortLink $link): void
    {
        $poll = $link->poll;
        $now = now();

        if ($poll->status === PollStatus::Draft) {
            throw new PollAccessException(404);
        }

        if ($link->trashed() || $poll->trashed()) {
            throw new PollAccessException(410, 'Опрос больше не доступен');
        }

        if (! $link->is_active || $link->isExpired()) {
            throw new PollAccessException(403, 'Ссылка недействительна');
        }

        if ($poll->status !== PollStatus::Published) {
            throw new PollAccessException(403, 'Опрос не проводится');
        }

        if ($poll->starts_at !== null && $poll->starts_at->gt($now)) {
            throw new PollAccessException(403, 'Опрос не проводится', $poll->starts_at);
        }

        if ($poll->ends_at !== null && $poll->ends_at->lte($now)) {
            throw new PollAccessException(403, 'Опрос не проводится');
        }

        if ($link->isLimitReached()) {
            throw new PollAccessException(403, 'Лимит прохождений исчерпан');
        }
    }

    /** Переход считается, но повторные открытия тем же браузером 30 минут не учитываются. */
    public function registerView(Request $request, ShortLink $link): void
    {
        $name = "v_{$link->id}";

        if ($request->cookie($name)) {
            return;
        }

        ShortLink::whereKey($link->id)->increment('views_count');
        Cookie::queue($name, '1', 30);
    }
}