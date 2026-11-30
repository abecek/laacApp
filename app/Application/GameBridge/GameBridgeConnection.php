<?php

declare(strict_types=1);

namespace App\Application\GameBridge;

use App\Application\GameBridge\Contracts\GameBridgeProviderInterface;
use App\Application\GameBridge\Contracts\GameBridgeTransportInterface;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameBridge\GameBridgeException;

final readonly class GameBridgeConnection
{
    public function __construct(
        private ResolveActiveGameDriver $drivers,
        private GameDriverConfiguration $configuration,
    ) {}

    /**
     * Resolve through the active profile, never directly from the public UI or a hard-coded game connection.
     *
     * @throws GameBridgeException If the bridge is disabled or unsupported.
     * @throws GameDriverOperationException If the active driver cannot initialize.
     */
    public function transport(): GameBridgeTransportInterface
    {
        if (! filter_var(config('game-bridge.enabled'), FILTER_VALIDATE_BOOL)) {
            throw new GameBridgeException('Game bridge is disabled.');
        }
        $driver = $this->drivers->resolve();
        if (! $driver instanceof GameBridgeProviderInterface) {
            throw new GameBridgeException('This game profile does not support the game bridge.');
        }

        return $driver->bridgeTransport();
    }

    /**
     * Fail closed on stale, future-dated or incompatible heartbeat data before issuing a new command.
     *
     * @throws GameBridgeException If no compatible consumer currently advertises this operation.
     * @throws GameDriverOperationException If the active driver cannot initialize.
     */
    public function requireOperation(string $operation, ?string $missingMessage = null): void
    {
        if (! in_array($operation, $this->capabilities(), true)) {
            throw new GameBridgeException($missingMessage
                ?? 'A compatible game bridge is unavailable or its heartbeat is stale.');
        }
    }

    /**
     * Check a fresh set of capabilities when a feature may safely wait for the source to become ready.
     *
     * @param  list<string>  $operations
     */
    public function supports(array $operations): bool
    {
        try {
            return array_diff($operations, $this->capabilities()) === [];
        } catch (GameBridgeException|GameDriverOperationException $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Read a fresh capability list for the active server and profile.
     *
     * @return list<string>
     *
     * @throws GameBridgeException If no compatible consumer heartbeat is available.
     * @throws GameDriverOperationException If the active driver cannot initialize.
     */
    public function capabilities(): array
    {
        $status = $this->transport()->status($this->configuration->serverKey());
        $stale = max(5, min(300, (int) config('game-bridge.stale_after_seconds', 15)));
        if ($status === null || $status['protocol'] !== 1 || $status['profile'] !== $this->configuration->profile()
            || $status['checkedAt'] < time() - $stale || $status['checkedAt'] > time() + 5) {
            throw new GameBridgeException('A compatible game bridge is unavailable or its heartbeat is stale.');
        }

        return $status['capabilities'];
    }
}
