<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

final readonly class SitemapGenerationResultData
{
    public function __construct(
        public string $outputPath,
        public int $urlCount,
        public int $duplicateCount,
        public int $byteCount,
    ) {}
}
