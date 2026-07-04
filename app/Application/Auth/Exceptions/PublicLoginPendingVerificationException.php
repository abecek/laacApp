<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PublicLoginPendingVerificationException extends RuntimeException
{
    /**
     * Explain that a known pending account must be activated before login.
     */
    public function __construct()
    {
        parent::__construct('Your account is waiting for email activation.');
    }
}
