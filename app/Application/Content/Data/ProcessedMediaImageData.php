<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

final readonly class ProcessedMediaImageData
{
    public function __construct(
        public string $originalContents,
        public string $thumbnailContents,
        public string $mimeType,
        public string $extension,
        public int $width,
        public int $height,
        public int $thumbnailWidth,
        public int $thumbnailHeight,
    ) {}
}
