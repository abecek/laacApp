<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\MediaAssetUsageData;
use App\Application\Content\MediaAssetUsageSource;
use App\Application\Theme\PublicThemeBranding;
use App\Models\Content\MediaAsset;

final readonly class ThemeBannerMediaUsageSource implements MediaAssetUsageSource
{
    public function __construct(private PublicThemeBranding $branding) {}

    /** Protect selected logos for every installed theme, including inactive themes. */
    public function usages(MediaAsset $asset): iterable
    {
        foreach (PublicThemeBranding::BANNERS as $theme => $label) {
            if ($this->branding->bannerUuid($theme) === $asset->uuid) {
                yield new MediaAssetUsageData('theme_banner', $theme, __($label));
            }
        }
    }
}
