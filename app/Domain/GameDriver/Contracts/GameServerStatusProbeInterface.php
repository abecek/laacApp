<?php

declare(strict_types=1);

namespace App\Domain\GameDriver\Contracts;

interface GameServerStatusProbeInterface
{
    /** Confirm that the game server responds to its status protocol, not just that its TCP port is open. */
    public function responds(string $host, int $port): bool;
}
