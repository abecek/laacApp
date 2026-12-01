<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Application\Theme\PublicThemeBranding;
use App\Models\Content\MediaAsset;

final readonly class PublicThemeMediaUsageSource implements MediaAssetUsageSource
{
    public function __construct(private PublicThemeBranding $branding) {}

    /** Protect the selected appearance images from deletion. */
    public function usages(MediaAsset $asset): iterable
    {
        if ($this->branding->bannerUuid() === $asset->uuid) {
            yield new MediaAssetUsageData('theme_banner', 'public_header', __('Header banner'));
        }

        if ($this->branding->backgroundUuid() === $asset->uuid) {
            yield new MediaAssetUsageData('theme_background', 'public_page', __('Page background'));
        }
    }
}
