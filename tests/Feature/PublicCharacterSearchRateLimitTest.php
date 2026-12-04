<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Exceptions\CharacterSearchThrottledException;
use App\Application\GameCharacter\Profiles\PublicCharacterSearchRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCharacterSearchRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_searches_are_rate_limited_by_source_without_affecting_another_source(): void
    {
        config()->set('game-characters.search.guest_rate_limit', 1);
        config()->set('game-characters.search.rate_limit_decay_seconds', 60);
        $limiter = app(PublicCharacterSearchRateLimiter::class);

        $limiter->hit(null, '192.0.2.10');
        $limiter->hit(null, '192.0.2.11');

        $this->expectException(CharacterSearchThrottledException::class);
        $limiter->hit(null, '192.0.2.10');
    }

    public function test_authenticated_users_have_an_independent_higher_limit(): void
    {
        config()->set('game-characters.search.guest_rate_limit', 1);
        config()->set('game-characters.search.authenticated_rate_limit', 2);
        $limiter = app(PublicCharacterSearchRateLimiter::class);

        $limiter->hit(10, '192.0.2.10');
        $limiter->hit(10, '192.0.2.99');
        $limiter->hit(11, '192.0.2.10');

        $this->expectException(CharacterSearchThrottledException::class);
        $limiter->hit(10, '192.0.2.10');
    }
}
