<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameDriver\GameDriverConfiguration;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GameDriverConfigurationTest extends TestCase
{
    public function test_safe_defaults_disable_driver_and_schedules(): void
    {
        $configuration = new GameDriverConfiguration(new Repository([
            'game-driver' => $this->validConfiguration(),
        ]));

        $configuration->ensureIsValid();

        $this->assertSame('null', $configuration->activeDriverKey());
        $this->assertSame('primary', $configuration->serverKey());
        $this->assertFalse($configuration->characterBulkEnabled());
        $this->assertFalse($configuration->characterDeltaEnabled());
        $this->assertFalse($configuration->onlineEnabled());
    }

    public function test_invalid_driver_identifier_is_rejected(): void
    {
        $values = $this->validConfiguration();
        $values['driver'] = 'App\\UnsafeDriver';
        $configuration = new GameDriverConfiguration(new Repository(['game-driver' => $values]));

        $this->expectException(InvalidArgumentException::class);
        $configuration->ensureIsValid();
    }

    public function test_laravel_environment_null_sentinel_disables_the_driver(): void
    {
        $values = $this->validConfiguration();
        $values['driver'] = null;
        $configuration = new GameDriverConfiguration(new Repository(['game-driver' => $values]));

        $configuration->ensureIsValid();

        $this->assertSame('null', $configuration->activeDriverKey());
    }

    public function test_enabled_schedule_must_be_a_valid_cron_expression(): void
    {
        $values = $this->validConfiguration();
        $values['sync']['online']['enabled'] = true;
        $values['sync']['online']['schedule'] = 'whenever';
        $configuration = new GameDriverConfiguration(new Repository(['game-driver' => $values]));

        $this->expectException(InvalidArgumentException::class);
        $configuration->ensureIsValid();
    }

    public function test_invalid_schedule_flag_is_not_silently_treated_as_disabled(): void
    {
        $values = $this->validConfiguration();
        $values['sync']['characters']['bulk']['enabled'] = 'sometimes';
        $configuration = new GameDriverConfiguration(new Repository(['game-driver' => $values]));

        $this->expectException(InvalidArgumentException::class);
        $configuration->ensureIsValid();
    }

    /** @return array<string, mixed> */
    private function validConfiguration(): array
    {
        return [
            'driver' => 'null',
            'profile' => 'auto',
            'server_key' => 'primary',
            'sync' => [
                'batch_size' => 500,
                'lock_seconds' => 3600,
                'characters' => [
                    'bulk' => ['enabled' => false, 'schedule' => '0 * * * *'],
                    'delta' => ['enabled' => false, 'schedule' => '*/5 * * * *'],
                ],
                'online' => ['enabled' => false, 'schedule' => '* * * * *'],
            ],
        ];
    }
}
