<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use App\Application\Account\RecoveryKeyLookupDigester;
use InvalidArgumentException;
use Tests\TestCase;

class RecoveryKeyLookupConfigurationTest extends TestCase
{
    private const string CURRENT_KEY = 'base64:VFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFRUVFQ=';

    private const string PREVIOUS_KEY = 'base64:UFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFA=';

    public function test_valid_key_ring_exposes_current_key_and_context_separated_digests(): void
    {
        config()->set('accounts.recovery_key.lookup.current_key_id', 'current');
        config()->set(
            'accounts.recovery_key.lookup.keys',
            'previous:'.self::PREVIOUS_KEY.',current:'.self::CURRENT_KEY,
        );

        $configuration = app(RecoveryKeyLookupConfiguration::class);
        $digester = app(RecoveryKeyLookupDigester::class);
        $lookup = $digester->current('RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF');
        $candidates = $digester->candidates('RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF');

        $this->assertSame('current', $configuration->currentKeyId());
        $this->assertSame(['previous', 'current'], array_keys($configuration->keys()));
        $this->assertSame('current', $lookup->keyId);
        $this->assertSame(['current', 'previous'], array_column($candidates, 'keyId'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $lookup->digest);
        $this->assertNotSame(
            $lookup->digest,
            $digester->rateLimitFingerprint('RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
        );
    }

    public function test_configuration_rejects_missing_weak_duplicate_and_unselected_keys(): void
    {
        $invalidSettings = [
            ['', ''],
            ['current', 'current:base64:dG9vLXNob3J0'],
            ['current', 'current:'.self::CURRENT_KEY.',current:'.self::PREVIOUS_KEY],
            ['current', 'current:'.self::CURRENT_KEY.',duplicate:'.self::CURRENT_KEY],
            ['missing', 'current:'.self::CURRENT_KEY],
            ['current', 'invalid-entry'],
        ];

        foreach ($invalidSettings as [$currentKeyId, $keys]) {
            config()->set('accounts.recovery_key.lookup.current_key_id', $currentKeyId);
            config()->set('accounts.recovery_key.lookup.keys', $keys);

            try {
                app(RecoveryKeyLookupConfiguration::class)->ensureIsValid();
                $this->fail('Invalid recovery-key lookup configuration should have been rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_configuration_limits_the_number_of_keys_retained_during_rotation(): void
    {
        config()->set('accounts.recovery_key.lookup.current_key_id', 'one');
        config()->set('accounts.recovery_key.lookup.keys', implode(',', [
            'one:'.self::CURRENT_KEY,
            'two:'.self::PREVIOUS_KEY,
            'three:'.self::CURRENT_KEY,
            'four:'.self::PREVIOUS_KEY,
        ]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At most three');

        app(RecoveryKeyLookupConfiguration::class)->ensureIsValid();
    }
}
