<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameGuild\Access\GuildBurstLimiter;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GuildBurstLimiterTest extends TestCase
{
    public function test_short_window_blocks_a_burst_then_recovers_without_blocking_other_actors(): void
    {
        Cache::flush();
        config()->set('game-guilds.account_burst', 3);
        $limiter = app(GuildBurstLimiter::class);
        foreach ([1, 2, 3] as $attempt) {
            $limiter->hit('account', 98765);
        }
        try {
            $limiter->hit('account', 98765);
            $this->fail('Fourth request bypassed the burst limit.');
        } catch (ValidationException) {
            $limiter->hit('account', 98766);
            $limiter->hit('admin', 98765);
            $this->travel(11)->seconds();
            $limiter->hit('account', 98765);
            $this->assertSame(1, app(RateLimiter::class)
                ->attempts('guild-burst:account:98765'));
        }
    }
}
