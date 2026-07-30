<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Security\SecurityOperationsLogConfiguration;
use InvalidArgumentException;
use Tests\TestCase;

class SecurityOperationsLogConfigurationTest extends TestCase
{
    public function test_security_operations_log_rotates_daily_with_bounded_retention(): void
    {
        $this->assertSame('daily', config('logging.channels.security_operations.driver'));
        $this->assertSame(14, config('logging.channels.security_operations.days'));
        $this->assertSame(14, app(SecurityOperationsLogConfiguration::class)->retentionDays());
    }

    public function test_invalid_security_operations_log_retention_is_rejected(): void
    {
        foreach ([0, 3_651, 'fourteen'] as $invalidRetention) {
            config()->set('logging.security_operations_log_retention_days', $invalidRetention);

            try {
                app(SecurityOperationsLogConfiguration::class)->ensureIsValid();
                $this->fail('Invalid security operations log retention should have been rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
