<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncMode;

final readonly class GameSyncContextData
{
    public function __construct(
        public int $runId,
        public string $serverKey,
        public string $driverKey,
        public string $driverProfile,
        public GameSyncDataset $dataset,
        public GameSyncMode $mode,
    ) {}
}
