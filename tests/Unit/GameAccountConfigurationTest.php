<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameAccount\GameAccountConfiguration;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GameAccountConfigurationTest extends TestCase
{
    public function test_disabled_integration_does_not_require_runtime_credentials(): void
    {
        $configuration = $this->configuration();

        $configuration->ensureIsValid();

        $this->assertFalse($configuration->enabled());
        $this->assertFalse($configuration->blockUnverifiedLogin());
    }

    public function test_enabled_integration_requires_a_separate_runtime_database_identity(): void
    {
        $configuration = $this->configuration(['game-account.enabled' => true]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('GAME_DB_RUNTIME_USERNAME');

        $configuration->ensureIsValid();
    }

    public function test_enabled_integration_accepts_bounded_reconciliation_configuration(): void
    {
        $configuration = $this->configuration([
            'game-account.enabled' => true,
            'database.connections.game_runtime.username' => 'laac_runtime',
            'game-account.reconciliation.enabled' => true,
            'game-account.reconciliation.schedule' => '*/10 * * * *',
            'game-account.reconciliation.batch_size' => 100,
        ]);

        $configuration->ensureIsValid();

        $this->assertTrue($configuration->reconciliationEnabled());
        $this->assertSame(100, $configuration->reconciliationBatchSize());
    }

    public function test_invalid_schedule_and_unbounded_batch_are_rejected(): void
    {
        $invalidSchedule = $this->configuration([
            'game-account.reconciliation.schedule' => 'whenever convenient',
        ]);

        try {
            $invalidSchedule->ensureIsValid();
            $this->fail('Expected an invalid reconciliation schedule to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('cron expression', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->configuration(['game-account.reconciliation.batch_size' => 1001])->ensureIsValid();
    }

    /** @param array<string, mixed> $overrides */
    private function configuration(array $overrides = []): GameAccountConfiguration
    {
        $repository = new Repository([
            'game-account' => [
                'enabled' => false,
                'block_unverified_login' => false,
                'runtime_connection_name' => 'game_runtime',
                'provisioning_prepared_timeout_seconds' => 300,
                'reconciliation' => [
                    'enabled' => false,
                    'schedule' => '*/10 * * * *',
                    'batch_size' => 100,
                ],
            ],
            'database' => [
                'connections' => [
                    'game_runtime' => ['username' => ''],
                ],
            ],
        ]);

        foreach ($overrides as $key => $value) {
            $repository->set($key, $value);
        }

        return new GameAccountConfiguration($repository);
    }
}
