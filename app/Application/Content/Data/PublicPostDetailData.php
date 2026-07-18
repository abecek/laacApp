<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use App\Domain\Content\ContentType;
use Carbon\CarbonImmutable;

final readonly class PublicPostDetailData
{
    public function __construct(
        public int $id,
        public ContentType $type,
        public string $title,
        public string $slug,
        public ?string $excerpt,
        public ?string $body,
        public ?CarbonImmutable $publishedAt,
        public ?PublicPostCategoryData $category,
        public PublicPostLocalizationData $localization,
    ) {}
}
