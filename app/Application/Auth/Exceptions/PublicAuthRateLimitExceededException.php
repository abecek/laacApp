<?php

declare(strict_types=1);

namespace App\Application\Auth\Exceptions;

use RuntimeException;

class PublicAuthRateLimitExceededException extends RuntimeException
{
    /**
     * Describe a public auth rate limit hit without exposing internal limiter keys.
     */
    public function __construct(
        public readonly int $availableInSeconds,
    ) {
        parent::__construct('Too many attempts. Please try again later.');
    }
}
