<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PasswordTokenInvalidException extends RuntimeException
{
    protected $message = 'This password management link is invalid or has already been used.';
}
