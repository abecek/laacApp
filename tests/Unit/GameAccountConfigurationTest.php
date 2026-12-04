<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameAccount\GameAccountReconstructionConfiguration;
use Illuminate\Config\Repository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $configuration->validateSettings();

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

    public function test_reconstruction_defaults_are_dormant_and_bounded(): void
    {
        $reconstruction = $this->reconstruction();

        $reconstruction->ensureIsValid();

        $this->assertFalse(
            $reconstruction->enabled(),
            'Link delivery must stay off until an operator has reviewed imported conflicts.',
        );
        $this->assertSame('*/15 * * * *', $reconstruction->schedule());
        $this->assertSame(900, $reconstruction->lockSeconds());
        $this->assertSame(500, $reconstruction->importBatchSize());
        $this->assertSame(50, $reconstruction->sendBatchSize());
        $this->assertSame(3, $reconstruction->maxSendAttempts());
        $this->assertSame(72, $reconstruction->tokenTtlHours());
        $this->assertSame(300, $reconstruction->completionPreparedTimeoutSeconds());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('outOfBoundsReconstructionConfiguration')]
    public function test_out_of_bounds_reconstruction_configuration_is_rejected(array $overrides): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->configuration($overrides)->ensureIsValid();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function outOfBoundsReconstructionConfiguration(): array
    {
        return [
            'invalid schedule' => [['game-account.reconstruction.schedule' => 'every so often']],
            'lock too short' => [['game-account.reconstruction.lock_seconds' => 29]],
            'import batch too large' => [['game-account.reconstruction.import_batch_size' => 5001]],
            'send batch below one' => [['game-account.reconstruction.send_batch_size' => 0]],
            'send attempts too many' => [['game-account.reconstruction.max_send_attempts' => 21]],
            'token ttl below one hour' => [['game-account.reconstruction.token_ttl_hours' => 0]],
            'token ttl beyond a month' => [['game-account.reconstruction.token_ttl_hours' => 721]],
            'completion timeout too short' => [[
                'game-account.reconstruction.completion_prepared_timeout_seconds' => 29,
            ]],
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function repository(array $overrides = []): Repository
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
                'reconstruction' => [
                    'enabled' => false,
                    'schedule' => '*/15 * * * *',
                    'lock_seconds' => 900,
                    'import_batch_size' => 500,
                    'send_batch_size' => 50,
                    'max_send_attempts' => 3,
                    'token_ttl_hours' => 72,
                    'completion_prepared_timeout_seconds' => 300,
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

        return $repository;
    }

    /** @param array<string, mixed> $overrides */
    private function configuration(array $overrides = []): GameAccountConfiguration
    {
        $repository = $this->repository($overrides);

        return new GameAccountConfiguration(
            $repository,
            new GameAccountReconstructionConfiguration($repository),
        );
    }

    /** @param array<string, mixed> $overrides */
    private function reconstruction(array $overrides = []): GameAccountReconstructionConfiguration
    {
        return new GameAccountReconstructionConfiguration($this->repository($overrides));
    }
}
