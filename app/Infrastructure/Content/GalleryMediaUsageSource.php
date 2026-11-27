<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Models\Content\GalleryPhoto;
use App\Models\Content\MediaAsset;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class GalleryMediaUsageSource implements MediaAssetUsageSource
{
    public function usages(MediaAsset $asset): iterable
    {
        foreach (GalleryPhoto::query()->where('media_asset_id', $asset->id)->where('is_published', true)
            ->with('album')->get() as $photo) {
            yield new MediaAssetUsageData('gallery', $photo->media_album_id, $photo->album->name);
        }
    }
}
