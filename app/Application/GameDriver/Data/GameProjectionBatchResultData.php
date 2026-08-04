<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

final readonly class GameProjectionBatchResultData
{
    public function __construct(
        public int $created,
        public int $updated,
    ) {}
}
