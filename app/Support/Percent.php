<?php

namespace App\Support;

class Percent
{
    /**
     * Метод наибольшего остатка: целые проценты, сумма ровно 100.
     * При равных остатках преимущество у элемента, идущего раньше (меньший порядковый номер).
     *
     * @param array<int|string,int> $counts
     * @return array<int|string,int>
     */
    public static function largestRemainder(array $counts): array
    {
        $total = array_sum($counts);

        if ($total === 0) {
            return array_map(fn () => 0, $counts);
        }

        $floors = [];
        $remainders = [];
        $order = 0;

        foreach ($counts as $key => $count) {
            $raw = $count * 100;
            $floors[$key] = intdiv($raw, $total);
            $remainders[$key] = ['rem' => $raw % $total, 'order' => $order++];
        }

        $left = 100 - array_sum($floors);

        uasort($remainders, fn ($a, $b) => [$b['rem'], $a['order']] <=> [$a['rem'], $b['order']]);

        foreach (array_keys($remainders) as $key) {
            if ($left <= 0) {
                break;
            }
            $floors[$key]++;
            $left--;
        }

        return $floors;
    }
}