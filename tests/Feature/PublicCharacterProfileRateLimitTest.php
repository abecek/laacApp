<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class PublicCharacterProfileRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_allows_sixty_requests_and_counts_not_found_across_names_and_locales(): void
    {
        $this->assertTrue(app(PublicCharacterConfiguration::class)->profileRateLimitEnabled());
        $this->assertSame(60, app(PublicCharacterConfiguration::class)->profileRateLimitPerMinute());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (range(1, 60) as $number) {
            $this->get('/characters/Missing'.$number)->assertNotFound();
        }
        $response = $this->get('/pl/characters/AnotherMissing')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        $this->get('/br/characters/YetAnother')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->get('/characters/Missing')->assertNotFound();
    }

    public function test_successful_profiles_share_the_limit_with_missing_names_and_it_expires(): void
    {
        config()->set('game-characters.profile.rate_limit_per_minute', 2);
        config()->set('game-worlds.default', 'primary');
        config()->set('game-worlds.worlds', [
            'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
        ]);
        GameCharacter::query()->create([
            'server_key' => 'primary', 'driver_key' => 'tfs', 'driver_profile' => 'nekiro-1.5-8.6',
            'external_character_id' => '1', 'external_account_id' => '1', 'name' => 'Alpha',
            'name_normalized' => 'alpha', 'level' => 10, 'experience' => '100', 'vocation_key' => '0',
            'sex_key' => 'male', 'visible' => true, 'privileged' => false,
        ]);
        $this->get('/characters/Alpha')->assertOk();
        $this->get('/characters/Missing')->assertNotFound();
        $this->get('/characters/Alpha')->assertStatus(429);
        $this->travel(61)->seconds();
        $this->get('/characters/Alpha')->assertOk();
    }

    public function test_disabled_limiter_does_not_enforce_the_configured_allowance(): void
    {
        config()->set('game-characters.profile.rate_limit_enabled', false);
        config()->set('game-characters.profile.rate_limit_per_minute', 1);
        foreach (['/characters/Missing', '/pl/characters/Missing', '/br/characters/Missing'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_logging_in_or_switching_users_does_not_reset_the_source_ip_allowance(): void
    {
        config()->set('game-characters.profile.rate_limit_per_minute', 1);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20']);
        $this->get('/characters/Missing')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/characters/Another')->assertStatus(429);
        $this->actingAs(User::factory()->create())->get('/pl/characters/Missing')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.21']);
        $this->get('/characters/Missing')->assertNotFound();
    }

    public function test_invalid_limit_configuration_is_rejected(): void
    {
        config()->set('game-characters.profile.rate_limit_per_minute', 0);
        $this->expectException(InvalidArgumentException::class);
        app(PublicCharacterConfiguration::class)->ensureIsValid();
    }

    public function test_invalid_enabled_flag_is_rejected(): void
    {
        config()->set('game-characters.profile.rate_limit_enabled', 'invalid');
        $this->expectException(InvalidArgumentException::class);
        app(PublicCharacterConfiguration::class)->ensureIsValid();
    }
}
