<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use App\Domain\Content\ContentBodyFormat;

final readonly class PublicPostLocalizationData
{
    /**
     * @param  array<string, string>  $availableSlugs
     * @param  array<string, string>  $indexableSlugs
     */
    public function __construct(
        public ContentBodyFormat $bodyFormat,
        public string $requestedLocale,
        public string $resolvedLocale,
        public bool $isFallback,
        public array $availableSlugs,
        public array $indexableSlugs,
        public PublicPostSeoData $seo,
    ) {}
}
