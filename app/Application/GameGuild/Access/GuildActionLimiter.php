<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Access;

use App\Application\GameGuild\GuildConfiguration;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GuildActionLimiter
{
    public function __construct(
        private RateLimiter $limiter,
        private GuildConfiguration $configuration,
        private GuildBurstLimiter $bursts,
    ) {}

    /**
     * @throws ValidationException If this account exceeds the independent creation allowance.
     * @throws InvalidArgumentException If the configured allowance is invalid.
     */
    public function creation(User $actor): void
    {
        $this->hit($actor, 'create', $this->configuration->number('creation_requests_per_hour', 1, 100));
    }

    /**
     * @throws ValidationException If repeated portal management changes exceed the shared allowance.
     * @throws InvalidArgumentException If the configured allowance is invalid.
     * @throws Throwable If the shared cache/atomic burst lock fails; protection is not bypassed.
     */
    public function management(User $actor): void
    {
        $this->bursts->hit('account', $actor->id);
        $this->hit($actor, 'manage', $this->configuration->number('requests_per_hour', 1, 1000));
    }

    /** @throws ValidationException If the configured mutation allowance is exhausted. */
    private function hit(User $actor, string $purpose, int $maximum): void
    {
        $key = 'guild-write:'.$purpose.':'.$actor->id;
        if ($this->limiter->tooManyAttempts($key, $maximum)) {
            throw ValidationException::withMessages([
                'guild' => __('Too many guild requests. Please try again later.'),
            ]);
        }
        $this->limiter->hit($key, 3600);
    }
}
