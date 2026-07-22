<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Models\Content\MediaAsset;

final readonly class MediaAssetUsageCatalog
{
    /** @param iterable<MediaAssetUsageSource> $sources */
    public function __construct(
        private iterable $sources,
    ) {}

    /** @return list<MediaAssetUsageData> */
    public function usages(MediaAsset $asset): array
    {
        $usages = [];

        foreach ($this->sources as $source) {
            foreach ($source->usages($asset) as $usage) {
                $usages[] = $usage;
            }
        }

        return $usages;
    }

    public function count(MediaAsset $asset): int
    {
        return count($this->usages($asset));
    }
}
