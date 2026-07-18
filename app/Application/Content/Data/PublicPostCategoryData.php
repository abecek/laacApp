<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use App\Domain\Content\ContentType;

final readonly class PublicPostCategoryData
{
    public function __construct(
        public int $id,
        public ContentType $type,
        public string $title,
        public string $slug,
    ) {}
}
