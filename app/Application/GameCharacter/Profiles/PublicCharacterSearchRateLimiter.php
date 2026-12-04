<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

use App\Application\GameCharacter\Exceptions\CharacterSearchThrottledException;
use Illuminate\Cache\RateLimiter;

final readonly class PublicCharacterSearchRateLimiter
{
    public function __construct(
        private PublicCharacterConfiguration $configuration,
        private RateLimiter $rateLimiter,
    ) {}

    /** Count one intentional public search by user identity or a non-reversible source fingerprint. */
    public function hit(?int $userId, ?string $ipAddress): void
    {
        $key = $userId === null
            ? 'public-character-search:guest:'.hash('sha256', $ipAddress ?: 'unknown')
            : 'public-character-search:user:'.$userId;
        $maximumAttempts = $userId === null
            ? $this->configuration->guestRateLimit()
            : $this->configuration->authenticatedRateLimit();

        if ($this->rateLimiter->tooManyAttempts($key, $maximumAttempts)) {
            throw new CharacterSearchThrottledException(
                max(1, $this->rateLimiter->availableIn($key)),
            );
        }

        $this->rateLimiter->hit($key, $this->configuration->rateLimitDecaySeconds());
    }
}
