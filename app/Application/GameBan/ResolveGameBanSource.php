<?php

declare(strict_types=1);

namespace App\Application\GameBan;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameDriver\ResolveActiveGameDriver;
use App\Domain\GameBan\Contracts\GameBanSourceInterface;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameDriver\Contracts\GameDriverInterface;

final readonly class ResolveGameBanSource
{
    public function __construct(private ResolveActiveGameDriver $driver, private GameBanConfiguration $configuration) {}

    /**
     * Accept only a driver implementing the independent ban contract for the exact configured profile.
     *
     * @throws GameBanConflictException If the active profile has no supported ban integration.
     * @throws GameDriverOperationException If the active driver cannot be resolved.
     */
    public function resolve(): GameBanSourceInterface&GameDriverInterface
    {
        $driver = $this->driver->resolve();
        if (! $driver instanceof GameBanSourceInterface
            || $driver->descriptor()->profile !== $this->configuration->scope()['driver_profile']) {
            throw new GameBanConflictException('The configured game driver does not support account bans.');
        }

        return $driver;
    }
}
