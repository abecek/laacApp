<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthConfiguration;
use Illuminate\Cache\RateLimiter;

/**
 * Throttle reconstruction submissions per source address and per link.
 *
 * The limits are shared with failed public logins rather than configured separately: both protect a
 * guessable credential entry point, and one dial is easier for an operator to reason about than two.
 */
final readonly class GameAccountReconstructionRateLimiter
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
        private RateLimiter $rateLimiter,
    ) {}

    /** Key on the digest so a raw reconstruction token never enters the cache. */
    public function hitCompletion(?string $ipAddress, string $rawToken): void
    {
        $key = sprintf(
            'game-account:reconstruction-complete:%s:%s',
            $ipAddress ?: 'unknown',
            hash('sha256', $rawToken),
        );
        $maximumAttempts = $this->authConfig->loginFailedAttemptsLimit();

        if ($this->rateLimiter->tooManyAttempts($key, $maximumAttempts)) {
            throw new PublicAuthRateLimitExceededException($this->rateLimiter->availableIn($key));
        }

        $this->rateLimiter->hit($key, $this->authConfig->loginFailedAttemptsDecaySeconds());
    }
}
