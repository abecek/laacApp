<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

final class EmailChangeTokenInvalidException extends RuntimeException
{
    protected $message = 'This email change link is invalid or has already been used.';
}
