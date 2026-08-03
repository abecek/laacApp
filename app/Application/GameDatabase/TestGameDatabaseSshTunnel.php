<?php

declare(strict_types=1);

namespace App\Application\GameDatabase;

use App\Application\GameDatabase\Data\GameDatabaseTestResult;
use App\Domain\GameDatabase\Contracts\GameDatabaseTunnelProbeInterface;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Domain\GameDatabase\GameDatabaseTransport;
use InvalidArgumentException;

class TestGameDatabaseSshTunnel
{
    public function __construct(
        private readonly GameDatabaseConnectionConfiguration $configuration,
        private readonly GameDatabaseTunnelProbeInterface $probe,
    ) {}

    /**
     * Test the persistent forward without loading the SSH private key or passphrase into PHP.
     */
    public function test(): GameDatabaseTestResult
    {
        try {
            $transport = $this->configuration->transport();

            if ($transport === GameDatabaseTransport::Direct) {
                return new GameDatabaseTestResult(
                    GameDatabaseTestStatus::NotApplicable,
                    $transport,
                    'SSH tunneling is not enabled for the game database.',
                );
            }

            $this->configuration->ensureIsValid();
            $probeResult = $this->probe->probe(
                $this->configuration->tunnelEndpointHost(),
                $this->configuration->tunnelEndpointPort(),
                $this->configuration->connectTimeoutSeconds(),
            );
        } catch (InvalidArgumentException) {
            return new GameDatabaseTestResult(
                GameDatabaseTestStatus::Failed,
                GameDatabaseTransport::SshTunnel,
                'The SSH tunnel configuration is incomplete or invalid.',
                failureCategory: GameDatabaseFailureCategory::ConfigurationInvalid,
            );
        }

        return new GameDatabaseTestResult(
            $probeResult->successful ? GameDatabaseTestStatus::Successful : GameDatabaseTestStatus::Failed,
            $transport,
            $probeResult->successful
                ? 'The SSH tunnel is forwarding connections to the game database endpoint.'
                : 'The SSH tunnel is unavailable or its database target did not respond.',
            $probeResult->durationMilliseconds,
            $probeResult->failureCategory,
        );
    }
}
