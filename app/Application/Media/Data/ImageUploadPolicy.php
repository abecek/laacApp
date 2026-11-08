<?php

declare(strict_types=1);

namespace App\Application\Media\Data;

/** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
final readonly class ImageUploadPolicy
{
    /** @param list<string> $mimeTypes */
    public function __construct(
        public int $maxBytes,
        public int $maxWidth,
        public int $maxHeight,
        public int $maxPixels,
        public array $mimeTypes = ['image/jpeg', 'image/png', 'image/webp'],
        public int $minWidth = 1,
        public int $minHeight = 1,
        public bool $rejectAnimation = true,
    ) {}
}
