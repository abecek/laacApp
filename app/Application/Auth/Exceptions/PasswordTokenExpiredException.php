<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PasswordTokenExpiredException extends RuntimeException
{
    protected $message = 'This password management link has expired.';
}
