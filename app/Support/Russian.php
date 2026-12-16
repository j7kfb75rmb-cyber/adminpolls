<?php

namespace App\Support;

class Russian
{
    /**
     * Склонение по числу: 1 опрос, 2 опроса, 5 опросов, 11 опросов, 21 опрос, 111 опросов.
     */
    public static function plural(int $number, string $one, string $few, string $many): string
    {
        $n = abs($number);
        $mod100 = $n % 100;
        $mod10 = $n % 10;

        if ($mod100 >= 11 && $mod100 <= 14) {
            return $many;
        }

        return match (true) {
            $mod10 === 1 => $one,
            $mod10 >= 2 && $mod10 <= 4 => $few,
            default => $many,
        };
    }
}
