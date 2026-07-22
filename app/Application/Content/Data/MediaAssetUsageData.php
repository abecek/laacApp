<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

final readonly class MediaAssetUsageData
{
    public function __construct(
        public string $source,
        public int|string $sourceId,
        public string $label,
    ) {}
}
