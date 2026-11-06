<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

/** Keep source identity distinct from the resolved public label and filter group. */
final readonly class GameVocationData
{
    public function __construct(
        public string $sourceKey,
        public string $name,
        public string $groupKey,
        public string $groupName,
    ) {}
}
