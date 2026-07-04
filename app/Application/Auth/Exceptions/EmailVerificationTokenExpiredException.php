<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class EmailVerificationTokenExpiredException extends RuntimeException
{
    /**
     * Create an expired-token exception that can be mapped to a safe public page.
     */
    public static function new(): self
    {
        return new self('The email verification token has expired.');
    }
}
