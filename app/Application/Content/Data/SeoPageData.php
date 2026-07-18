<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use Carbon\CarbonImmutable;

final readonly class SeoPageData
{
    /** @param array<string, string> $alternates */
    public function __construct(
        public string $source,
        public string $sourceId,
        public string $locale,
        public string $canonicalUrl,
        public array $alternates,
        public string $seoTitle,
        public ?string $metaDescription,
        public CarbonImmutable $lastModifiedAt,
    ) {}
}
