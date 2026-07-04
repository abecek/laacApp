<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class EmailAlreadyVerifiedException extends RuntimeException
{
    /**
     * Create an exception for already-active public accounts.
     */
    public static function new(): self
    {
        return new self('This email address has already been verified.');
    }
}
