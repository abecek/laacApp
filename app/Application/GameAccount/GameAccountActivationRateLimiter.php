<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthConfiguration;
use Illuminate\Cache\RateLimiter;

/** Bound password attempts for email-link activation and authenticated game-account retries. */
final readonly class GameAccountActivationRateLimiter
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
        private RateLimiter $rateLimiter,
    ) {}

    /** Limit password confirmation attempts made through one email-verification link. */
    public function hitEmailVerification(?string $ipAddress, int $userId, string $rawToken): void
    {
        $this->hit(sprintf(
            'public-auth:verification-confirm:%s:%d:%s',
            $ipAddress ?: 'unknown',
            $userId,
            hash('sha256', $rawToken),
        ));
    }

    /** Limit authenticated retries by identity and source without retaining submitted credentials. */
    public function hitAuthenticatedRetry(int $userId, ?string $ipAddress): void
    {
        $this->hit(sprintf(
            'public-auth:game-account-activation:%d:%s',
            $userId,
            $ipAddress ?: 'unknown',
        ));
    }

    /** @throws PublicAuthRateLimitExceededException */
    private function hit(string $key): void
    {
        $maximumAttempts = $this->authConfig->loginFailedAttemptsLimit();

        if ($this->rateLimiter->tooManyAttempts($key, $maximumAttempts)) {
            throw new PublicAuthRateLimitExceededException($this->rateLimiter->availableIn($key));
        }

        $this->rateLimiter->hit($key, $this->authConfig->loginFailedAttemptsDecaySeconds());
    }
}
