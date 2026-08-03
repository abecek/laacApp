<?php

declare(strict_types=1);

namespace App\Domain\GameDatabase;

readonly class GameDatabaseProbeResult
{
    public function __construct(
        public bool $successful,
        public int $durationMilliseconds,
        public ?GameDatabaseFailureCategory $failureCategory = null,
    ) {}
}
