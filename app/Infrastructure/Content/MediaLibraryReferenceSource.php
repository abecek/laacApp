<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\ManagedMediaReferenceSource;
use App\Models\Content\MediaAsset;

final readonly class MediaLibraryReferenceSource implements ManagedMediaReferenceSource
{
    public function __construct(
        private ContentMediaConfiguration $configuration,
    ) {}

    public function protectedPaths(): iterable
    {
        $disk = $this->configuration->disk();
        $paths = [];

        MediaAsset::query()
            ->withTrashed()
            ->with('variants')
            ->whereNull('purged_at')
            ->orderBy('id')
            ->chunkById(200, function ($assets) use ($disk, &$paths): void {
                foreach ($assets as $asset) {
                    if ($asset->disk === $disk) {
                        $paths[$asset->path] = true;
                    }

                    foreach ($asset->variants as $variant) {
                        if ($variant->disk === $disk) {
                            $paths[$variant->path] = true;
                        }
                    }
                }
            });

        return array_keys($paths);
    }
}
