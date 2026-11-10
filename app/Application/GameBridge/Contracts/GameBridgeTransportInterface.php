<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Application\GameBridge\Data\GameBridgeCommandData;
use App\Domain\GameBridge\GameBridgeException;

interface GameBridgeTransportInterface
{
    /**
     * Deliver the same immutable envelope on every retry; a duplicate ID with different content is an error.
     *
     * @throws GameBridgeException If delivery is unavailable or its outcome is uncertain.
     */
    public function send(GameBridgeCommandData $command): void;

    /**
     * @return array{state: string, code: string|null, hash: string, server: string, profile: string,
     *     operation: string, protocol: int, expiresAt: int, data: array<array-key, mixed>}|null
     *
     * @throws GameBridgeException If the durable result cannot be read.
     */
    public function result(string $id): ?array;

    /**
     * @return array{profile: string, protocol: int, capabilities: list<string>, checkedAt: int}|null
     *
     * @throws GameBridgeException If heartbeat/schema information cannot be read.
     */
    public function status(string $server): ?array;
}
