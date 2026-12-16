<?php

namespace Tests\Unit;

use App\Support\Percent;
use PHPUnit\Framework\TestCase;

class PercentTest extends TestCase
{
    public function test_three_options_with_one_answer_each_give_34_33_33(): void
    {
        $this->assertSame([34, 33, 33], array_values(Percent::largestRemainder([1, 1, 1])));
    }

    public function test_example_from_the_task_sums_to_exactly_100(): void
    {
        $result = Percent::largestRemainder([10, 20, 5, 3]);

        $this->assertSame([26, 53, 13, 8], array_values($result));
        $this->assertSame(100, array_sum($result));
    }

    public function test_zero_answers_give_zero_percent_and_keys_are_preserved(): void
    {
        $this->assertSame([7 => 0, 9 => 0], Percent::largestRemainder([7 => 0, 9 => 0]));
        $this->assertSame(100, array_sum(Percent::largestRemainder([3 => 5, 4 => 7, 5 => 11])));
    }
}