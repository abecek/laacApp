<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Access;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final readonly class GuildReadRateLimiter
{
    public function __construct(
        private RateLimiter $limiter,
        private Request $request,
    ) {}

    /**
     * Cover Livewire POST renders as well as GET navigation, once per HTTP request.
     *
     * @throws TooManyRequestsHttpException If the IP exceeds sixty public guild reads per minute.
     */
    public function check(): void
    {
        if ($this->request->attributes->get('guild_read_counted') === true) {
            return;
        }
        $key = 'guild-read:'.hash('sha256', (string) $this->request->ip());
        if ($this->limiter->tooManyAttempts($key, 60)) {
            throw new TooManyRequestsHttpException($this->limiter->availableIn($key));
        }
        $this->limiter->hit($key, 60);
        $this->request->attributes->set('guild_read_counted', true);
    }
}
