<?php

namespace App\Exceptions;

use RuntimeException;

class CategoryHasPollsException extends RuntimeException
{
    public function __construct(public readonly int $pollsCount)
    {
        parent::__construct("Category has {$pollsCount} polls.");
    }
}
