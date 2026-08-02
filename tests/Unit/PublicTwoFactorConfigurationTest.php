<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Auth\PublicTwoFactorConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicTwoFactorConfigurationTest extends TestCase
{
    public function test_required_policy_applies_only_while_public_mfa_is_enabled(): void
    {
        config()->set('public-two-factor.enabled', false);
        config()->set('public-two-factor.required', true);
        $configuration = app(PublicTwoFactorConfiguration::class);

        $this->assertFalse($configuration->required());

        config()->set('public-two-factor.enabled', true);
        $this->assertTrue($configuration->required());
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function test_invalid_enabled_configuration_is_rejected(string $key, mixed $value): void
    {
        config()->set('public-two-factor.enabled', true);
        config()->set($key, $value);

        $this->expectException(InvalidArgumentException::class);
        app(PublicTwoFactorConfiguration::class)->ensureIsValid();
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'empty issuer' => ['public-two-factor.issuer', ''];
        yield 'recovery count' => ['public-two-factor.recovery_code_count', 5];
        yield 'code window' => ['public-two-factor.code_window', 3];
        yield 'challenge ttl' => ['public-two-factor.challenge_ttl_minutes', 0];
        yield 'challenge attempts' => ['public-two-factor.challenge_attempts', 21];
        yield 'reset attempts' => ['public-two-factor.reset_attempts', 0];
        yield 'reset decay' => ['public-two-factor.reset_decay_seconds', 30];
        yield 'reset delay' => ['public-two-factor.reset_delay_minutes', 2];
        yield 'reset schedule' => ['public-two-factor.reset_schedule', ''];
        yield 'batch size' => ['public-two-factor.reset_batch_size', 0];
    }
}
