<?php

declare(strict_types=1);

namespace App\Application\Theme;

use App\Application\Content\MediaAssetPickerCatalog;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Models\Content\MediaAsset;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class PublicThemeBranding
{
    public function __construct(
        private Repository $config,
        private MediaAssetPickerCatalog $media,
        private MediaAssetUrlGenerator $urls,
    ) {}

    /** Resolve the public header title before falling back to deployment names. */
    public function name(): string
    {
        foreach (['themes.public.header_title', 'themes.public.brand_name'] as $path) {
            $label = $this->config->get($path);
            if (is_string($label) && trim($label) !== '') {
                return trim($label);
            }
        }

        return (string) $this->config->get('app.name', 'LAAC Account Maker');
    }

    public function showsHeaderTitle(): bool
    {
        return (bool) $this->config->get('themes.public.show_header_title', true);
    }

    public function bannerUuid(): ?string
    {
        return $this->imageUuid('themes.public.banner');
    }

    public function backgroundUuid(): ?string
    {
        return $this->imageUuid('themes.public.page_background');
    }

    /** Format the Media Library URL as a quoted CSS image value. */
    public function backgroundImage(): ?string
    {
        $asset = $this->image($this->backgroundUuid());
        $url = $asset === null ? null : $this->urls->forAsset($asset);

        if ($url === null) {
            return null;
        }

        return 'url("'.strtr($url, ['\\' => '%5C', '"' => '%22', "\r" => '%0D', "\n" => '%0A', "\f" => '%0C']).'")';
    }

    /** @return array{url: string, width: int, height: int}|null */
    public function banner(): ?array
    {
        $asset = $this->image($this->bannerUuid());
        $url = $asset === null ? null : $this->urls->forAsset($asset);

        if ($asset === null || $url === null || $asset->width < 1 || $asset->height < 1) {
            return null;
        }

        return ['url' => $url, 'width' => $asset->width, 'height' => $asset->height];
    }

    private function imageUuid(string $path): ?string
    {
        $uuid = $this->config->get($path);

        return is_string($uuid) && Str::isUuid($uuid) ? $uuid : null;
    }

    private function image(?string $uuid): ?MediaAsset
    {
        return $uuid === null ? null : $this->media->findAsset($uuid);
    }
}
