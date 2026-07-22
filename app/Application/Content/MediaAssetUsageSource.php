<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Models\Content\MediaAsset;

interface MediaAssetUsageSource
{
    /** @return iterable<MediaAssetUsageData> */
    public function usages(MediaAsset $asset): iterable;
}
