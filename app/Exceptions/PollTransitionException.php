<?php

namespace App\Exceptions;

use RuntimeException;

/** Недопустимый переход статуса опроса (текст показывается пользователю). */
class PollTransitionException extends RuntimeException
{
}
