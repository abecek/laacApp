<?php

declare(strict_types=1);

namespace App\Application\Theme;

use App\Application\Content\MediaAssetPickerCatalog;
use App\Application\Content\MediaAssetUrlGenerator;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PublicThemeBranding
{
    /** @var array<string, string> */
    public const array BANNERS = ['main' => 'Main logo', 'harbor' => 'Harbor logo'];

    public function __construct(
        private Repository $config,
        private MediaAssetPickerCatalog $media,
        private MediaAssetUrlGenerator $urls,
    ) {}

    /** Use the front-end name for both headings, falling back to the application name. */
    public function name(): string
    {
        $label = $this->config->get('themes.public.brand_name');
        if (is_string($label) && trim($label) !== '') {
            return trim($label);
        }

        return (string) $this->config->get('app.name', 'LAAC Account Maker');
    }

    /** Read this theme's saved Media Library UUID. */
    public function bannerUuid(string $theme): ?string
    {
        $uuid = $this->config->get('themes.public.banners.'.$theme);

        return is_string($uuid) && Str::isUuid($uuid) ? $uuid : null;
    }

    /** @return array{url: string, width: int, height: int}|null */
    public function banner(string $theme): ?array
    {
        $uuid = $this->bannerUuid($theme);
        $asset = $uuid === null ? null : $this->media->findAsset($uuid);
        $url = $asset === null ? null : $this->urls->forAsset($asset);

        if ($asset === null || $url === null || $asset->width < 1 || $asset->height < 1) {
            return null;
        }

        return ['url' => $url, 'width' => $asset->width, 'height' => $asset->height];
    }
}
