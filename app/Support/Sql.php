<?php

namespace App\Support;

class Sql
{
    /** Экранирует служебные символы LIKE, чтобы «%» и «_» в поиске искались как обычные. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}