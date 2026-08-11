<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

final readonly class GameAccountLinkDeliveryResult
{
    public function __construct(
        public int $expiredSwept,
        public int $selected,
        public int $sent,
        public int $failed,
        public bool $dryRun,
        public int $durationMs,
    ) {}
}
