<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase\Contracts;

use App\Domain\GameDatabase\GameDatabaseProbeResult;

interface GameDatabaseTunnelProbeInterface
{
    /**
     * Confirm that the local forward accepts a connection and exposes the remote database greeting.
     */
    public function probe(string $host, int $port, int $timeoutSeconds): GameDatabaseProbeResult;
}
