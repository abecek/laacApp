<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase\Contracts;

use App\Domain\GameDatabase\GameDatabaseProbeResult;

interface GameDatabaseConnectionProbeInterface
{
    /**
     * Test authentication and one harmless query through the configured Laravel game connection.
     */
    public function probe(string $connectionName): GameDatabaseProbeResult;
}
