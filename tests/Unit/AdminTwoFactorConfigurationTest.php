<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Auth\AdminTwoFactorConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminTwoFactorConfigurationTest extends TestCase
{
    public function test_required_policy_is_effective_only_while_admin_mfa_is_globally_enabled(): void
    {
        config()->set('admin-two-factor.enabled', false);
        config()->set('admin-two-factor.required', true);

        $configuration = app(AdminTwoFactorConfiguration::class);

        $this->assertFalse($configuration->enabled());
        $this->assertFalse($configuration->required());

        config()->set('admin-two-factor.enabled', true);

        $this->assertTrue($configuration->required());
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function test_invalid_enabled_configuration_is_rejected(string $key, mixed $value): void
    {
        config()->set('admin-two-factor.enabled', true);
        config()->set($key, $value);

        $this->expectException(InvalidArgumentException::class);

        app(AdminTwoFactorConfiguration::class)->ensureIsValid();
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'empty issuer' => ['admin-two-factor.issuer', ''];
        yield 'too few recovery codes' => ['admin-two-factor.recovery_code_count', 5];
        yield 'too many recovery codes' => ['admin-two-factor.recovery_code_count', 21];
        yield 'negative code window' => ['admin-two-factor.code_window', -1];
        yield 'excessive code window' => ['admin-two-factor.code_window', 3];
    }

    public function test_disabled_configuration_does_not_block_emergency_application_boot(): void
    {
        config()->set('admin-two-factor.enabled', false);
        config()->set('admin-two-factor.issuer', '');
        config()->set('admin-two-factor.recovery_code_count', 0);

        app(AdminTwoFactorConfiguration::class)->ensureIsValid();

        $this->addToAssertionCount(1);
    }
}
