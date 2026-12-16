<?php

namespace App\Enums;

enum QuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';
    case Scale = 'scale';
    case Text = 'text';

    public function hasOptions(): bool
    {
        return in_array($this, [self::Single, self::Multiple], true);
    }
}
