<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class EmailVerificationTokenInvalidException extends RuntimeException
{
    /**
     * Create a generic invalid-token exception without exposing account state.
     */
    public static function new(): self
    {
        return new self('The email verification token is invalid.');
    }
}
