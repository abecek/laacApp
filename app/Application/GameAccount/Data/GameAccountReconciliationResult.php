<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

final readonly class GameAccountReconciliationResult
{
    public function __construct(
        public int $checked,
        public int $reconciled,
        public int $requiresAttention,
        public int $missing,
        public bool $dryRun,
        public int $durationMs,
    ) {}
}
