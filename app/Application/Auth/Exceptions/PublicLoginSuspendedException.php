<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PublicLoginSuspendedException extends RuntimeException
{
    /**
     * Explain a proven account suspension only after credentials were validated.
     */
    public function __construct()
    {
        parent::__construct('Your account is suspended. Please contact support if you believe this is a mistake.');
    }
}
