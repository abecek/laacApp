<?php

declare(strict_types=1);

namespace App\Application\GameAccount\Data;

final readonly class GameAccountClassificationResult
{
    public function __construct(
        public int $ready = 0,
        public int $conflicts = 0,
        public int $noContact = 0,
        public int $excluded = 0,
        public int $deletedExistingUser = 0,
    ) {}
}
