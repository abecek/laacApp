<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use App\Domain\GameDriver\GameDriverFailureCategory;
use App\Domain\GameDriver\GameSyncStatus;

final readonly class GameSyncResultData
{
    public function __construct(
        public GameSyncStatus $status,
        public string $message,
        public ?int $runId = null,
        public ?GameDriverFailureCategory $failureCategory = null,
        public int $read = 0,
        public int $created = 0,
        public int $updated = 0,
        public int $missing = 0,
    ) {}

    public function successful(): bool
    {
        return $this->status === GameSyncStatus::Completed;
    }
}
