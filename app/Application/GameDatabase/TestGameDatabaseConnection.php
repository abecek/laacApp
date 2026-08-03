<?php

declare(strict_types=1);

namespace App\Application\GameDatabase;

use App\Application\GameDatabase\Data\GameDatabaseTestResult;
use App\Domain\GameDatabase\Contracts\GameDatabaseConnectionProbeInterface;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Domain\GameDatabase\GameDatabaseTransport;
use InvalidArgumentException;

class TestGameDatabaseConnection
{
    public function __construct(
        private readonly GameDatabaseConnectionConfiguration $configuration,
        private readonly GameDatabaseConnectionProbeInterface $probe,
    ) {}

    /**
     * Test database authentication and SELECT access through the selected direct or SSH transport.
     */
    public function test(): GameDatabaseTestResult
    {
        $transport = GameDatabaseTransport::Direct;

        try {
            $transport = $this->configuration->transport();
            $this->configuration->ensureIsValid();
            $probeResult = $this->probe->probe($this->configuration->connectionName());
        } catch (InvalidArgumentException) {
            return new GameDatabaseTestResult(
                GameDatabaseTestStatus::Failed,
                $transport,
                'The game database connection configuration is incomplete or invalid.',
                failureCategory: GameDatabaseFailureCategory::ConfigurationInvalid,
            );
        }

        return new GameDatabaseTestResult(
            $probeResult->successful ? GameDatabaseTestStatus::Successful : GameDatabaseTestStatus::Failed,
            $transport,
            $probeResult->successful
                ? 'The game database accepted the configured credentials and a test query.'
                : $this->failureMessage($probeResult->failureCategory),
            $probeResult->durationMilliseconds,
            $probeResult->failureCategory,
        );
    }

    private function failureMessage(?GameDatabaseFailureCategory $failureCategory): string
    {
        return match ($failureCategory) {
            GameDatabaseFailureCategory::DatabaseAuthenticationFailed => 'The game database rejected the configured credentials.',
            GameDatabaseFailureCategory::DatabaseUnavailable => 'The game database endpoint is unavailable.',
            default => 'The game database test query failed.',
        };
    }
}
