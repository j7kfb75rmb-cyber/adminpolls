<?php

namespace Tests\Unit;

use App\Support\Russian;
use PHPUnit\Framework\TestCase;

class RussianPluralTest extends TestCase
{
    public function test_plural_forms_follow_russian_rules(): void
    {
        $cases = [
            0 => 'ответов', 1 => 'ответ', 2 => 'ответа', 3 => 'ответа', 4 => 'ответа',
            5 => 'ответов', 10 => 'ответов', 11 => 'ответов', 12 => 'ответов', 14 => 'ответов',
            21 => 'ответ', 22 => 'ответа', 25 => 'ответов', 101 => 'ответ', 111 => 'ответов',
            112 => 'ответов', 121 => 'ответ',
        ];

        foreach ($cases as $number => $expected) {
            $this->assertSame(
                $expected,
                Russian::plural($number, 'ответ', 'ответа', 'ответов'),
                "Неверное склонение для числа {$number}"
            );
        }
    }
}
