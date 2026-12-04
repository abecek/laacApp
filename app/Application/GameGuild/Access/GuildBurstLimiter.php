<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Access;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GuildBurstLimiter
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Serialize check/increment so parallel requests cannot bypass short-window limits.
     *
     * @throws ValidationException If the allowance is exhausted or its lock is busy.
     * @throws Throwable If the configured shared cache fails; do not silently bypass protection.
     */
    public function hit(string $purpose, int $id): void
    {
        $maximum = max(1, min(100, (int) config('game-guilds.'.$purpose.'_burst', 3)));
        $key = 'guild-burst:'.$purpose.':'.$id;
        try {
            Cache::lock($key.':lock', 5)->block(1, function () use ($key, $maximum): void {
                if ($this->limiter->tooManyAttempts($key, $maximum)) {
                    throw $this->rejected();
                }
                $this->limiter->hit($key, 10);
            });
        } catch (LockTimeoutException) {
            throw $this->rejected();
        }
    }

    /** Use the existing localized rejection for both exhausted allowances and concurrent lock contention. */
    private function rejected(): ValidationException
    {
        return ValidationException::withMessages(['guild' => __('Too many guild requests. Please try again later.')]);
    }
}
