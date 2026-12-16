<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Display
{
    /** В БД время в UTC, показываем в часовом поясе варианта (Europe/Moscow). */
    public static function dateTime(?CarbonInterface $date): string
    {
        return $date === null
            ? '—'
            : $date->copy()->timezone(config('polls.display_timezone'))->format('d.m.Y H:i');
    }

    /** Значение для <input type="datetime-local">. */
    public static function inputValue(?CarbonInterface $date): string
    {
        return $date === null
            ? ''
            : $date->copy()->timezone(config('polls.display_timezone'))->format('Y-m-d\TH:i');
    }
}