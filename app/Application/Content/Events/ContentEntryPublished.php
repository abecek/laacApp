<?php

declare(strict_types=1);

namespace App\Application\Content\Events;

use App\Domain\Content\ContentType;
use Carbon\CarbonImmutable;

final readonly class ContentEntryPublished
{
    public function __construct(
        public int $contentEntryId,
        public ContentType $type,
        public CarbonImmutable $publishedAt,
        public CarbonImmutable $normalizedAt,
    ) {}
}
