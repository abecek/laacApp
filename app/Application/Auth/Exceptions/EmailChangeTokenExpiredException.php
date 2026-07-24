<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

final class EmailChangeTokenExpiredException extends RuntimeException
{
    protected $message = 'This email change link has expired.';
}
