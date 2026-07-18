<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use Carbon\CarbonImmutable;

final readonly class PublicPostSeoData
{
    public function __construct(
        public ?string $title,
        public ?string $description,
        public bool $isIndexable,
        public CarbonImmutable $translationUpdatedAt,
    ) {}
}
