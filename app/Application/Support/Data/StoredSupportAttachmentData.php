<?php

declare(strict_types=1);

namespace App\Application\Support\Data;

final readonly class StoredSupportAttachmentData
{
    public function __construct(
        public string $path,
        public string $originalName,
        public string $mimeType,
        public int $sizeBytes,
    ) {}
}
