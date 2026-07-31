<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Account\RecoveryKeyFormat;
use App\Application\Account\RecoveryKeyGenerator;
use Tests\TestCase;

class RecoveryKeyFormatTest extends TestCase
{
    public function test_generator_emits_a_versioned_key_with_unchanged_random_entropy_length(): void
    {
        $generated = app(RecoveryKeyGenerator::class)->generate();

        $this->assertSame(RecoveryKeyFormat::MAX_LENGTH, strlen($generated));
        $this->assertMatchesRegularExpression('/^RK1-[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){5}$/', $generated);
        $this->assertTrue(app(RecoveryKeyFormat::class)->isValid($generated));
    }

    public function test_format_normalizes_case_but_rejects_unversioned_or_malformed_keys(): void
    {
        $format = app(RecoveryKeyFormat::class);

        $this->assertSame(
            'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF',
            $format->normalize(' rk1-aaaa-bbbb-cccc-dddd-eeee-ffff '),
        );
        $this->assertTrue($format->isValid('RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'));
        $this->assertFalse($format->isValid('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'));
        $this->assertFalse($format->isValid('RK2-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'));
        $this->assertFalse($format->isValid('RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFF0'));
        $this->assertFalse($format->isValid('RK1-IIII-BBBB-CCCC-DDDD-EEEE-FFFF'));
        $this->assertFalse($format->isValid('RK1-OOOO-BBBB-CCCC-DDDD-EEEE-FFFF'));
    }
}
