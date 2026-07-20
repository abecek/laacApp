<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

final readonly class PublicSeoMetadataData
{
    public function __construct(
        public ?string $title,
        public ?string $description,
        public ?bool $isActive,
        public ?bool $isIndexable,
    ) {}
}
