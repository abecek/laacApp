<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PublicLoginFailedException extends RuntimeException
{
    /**
     * Report a safe login failure without revealing whether the identity exists.
     */
    public function __construct()
    {
        parent::__construct('These credentials do not match an active account.');
    }
}
