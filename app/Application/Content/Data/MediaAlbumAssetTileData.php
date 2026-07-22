<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

/** Read-only presentation data for one image tile in the album manager. */
final readonly class MediaAlbumAssetTileData
{
    public function __construct(
        public int $id,
        public string $label,
        public ?string $url,
        public string $mimeType,
        public int $width,
        public int $height,
    ) {}
}
