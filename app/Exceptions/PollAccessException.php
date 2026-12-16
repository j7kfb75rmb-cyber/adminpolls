<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

/** Отказ в доступе к опросу: HTTP-код и заголовок для страницы (п. 5 задания). */
class PollAccessException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message = '',
        public readonly ?CarbonInterface $startsAt = null,
    ) {
        parent::__construct($message);
    }
}