<?php

declare(strict_types=1);

namespace App\Application\GameBridge\Contracts;

use App\Domain\GameBridge\GameBridgeException;

interface GameBridgeMetricsInterface
{
    /**
     * Read a previously published numeric snapshot; never scan the source command queue from portal rendering.
     *
     * @return array<string, mixed>|null
     *
     * @throws GameBridgeException If the optional source metrics table is unavailable or malformed.
     */
    public function metrics(string $server, string $profile): ?array;
}
