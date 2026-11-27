<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Localization\PublicLocaleRegistry;
use App\Models\Content\GalleryPhoto;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GalleryCatalog
{
    public function __construct(private PublicLocaleRegistry $locales) {}

    public function isEnabled(): bool
    {
        return (bool) config('gallery.enabled');
    }

    /** @return Builder<MediaAlbum> */
    public function albums(): Builder
    {
        return MediaAlbum::query()->inGallery()->orderBy('gallery_order')->orderBy('id');
    }

    /** Load one cover per album, using its first visible photo if the selected cover was removed. */
    public function cards(): LengthAwarePaginator
    {
        return $this->albums()->with(['galleryPhotos' => function ($photos): void {
            /** @var HasMany<GalleryPhoto, MediaAlbum> $photos */
            $selectedCover = MediaAlbum::query()->select('gallery_cover_asset_id')
                ->whereColumn('media_albums.id', 'gallery_photos.media_album_id');
            $photos->getQuery()->visible()->with('asset')
                ->orderByRaw('CASE WHEN media_asset_id = ('.$selectedCover->toSql().') THEN 0 ELSE 1 END')
                ->orderBy('sort_order')->orderBy('id');
            $photos->limit(1);
        }])->paginate(12)->through(fn (MediaAlbum $album): array => [
            ...$this->albumData($album),
            'cover' => $this->photoData($album->galleryPhotos->first(), $album),
        ]);
    }

    /** Resolve a public album by its stable slug. */
    public function album(string $slug): MediaAlbum
    {
        abort_unless($this->isEnabled(), 404);
        $album = $this->albums()->where('gallery_slug', $slug)->firstOrFail();
        abort_unless($album->gallery_slug === $slug, 404);

        return $album;
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    public function photos(MediaAlbum $album, bool $preview = false): LengthAwarePaginator
    {
        return $album->galleryPhotos()->visible()->with('asset')->orderBy('sort_order')->orderBy('id')
            ->paginate(24)->through(fn (GalleryPhoto $photo): array => $this->photoData($photo, $album, $preview));
    }

    public function publicAsset(string $slug, string $uuid): MediaAsset
    {
        $photo = $this->album($slug)->galleryPhotos()->visible()
            ->whereHas('asset', fn (Builder $asset): Builder => $asset->where('uuid', $uuid))
            ->with('asset.variants')->firstOrFail();
        abort_unless($photo->asset instanceof MediaAsset && $photo->asset->uuid === $uuid, 404);

        return $photo->asset;
    }

    /** Keep the same curated panel on desktop and mobile. */
    public function sidebar(): ?array
    {
        if (! $this->isEnabled() || ! config('gallery.sidebar_enabled')) {
            return null;
        }
        $album = $this->albums()->where('gallery_in_sidebar', true)->reorder()->inRandomOrder()->first()
            ?? $this->albums()->first();
        if (! $album instanceof MediaAlbum) {
            return null;
        }

        return [
            ...$this->albumData($album),
            'photos' => $album->galleryPhotos()->visible()->with('asset')->orderBy('sort_order')->orderBy('id')
                ->limit(6)->get()->map(fn (GalleryPhoto $photo): array => $this->photoData($photo, $album))->all(),
        ];
    }

    /** Resolve a display label and description for the requested language. */
    public function albumData(MediaAlbum $album, ?string $locale = null): array
    {
        $translations = $album->gallery_translations ?? [];
        $locale ??= app()->getLocale();
        $requested = $translations[$locale] ?? [];
        $fallback = $translations[$this->locales->fallback()] ?? [];
        $default = $translations[$this->locales->default()] ?? [];
        $languages = [];
        foreach ($this->locales->all() as $code => $definition) {
            if (filled($translations[$code]['title'] ?? null)) {
                $languages[] = $definition['html_language'];
            }
        }
        if (filled($default['title'] ?? null)) {
            $languages[] = 'x-default';
        }
        $fallbackTitle = ($fallback['title'] ?? null) ?: ($default['title'] ?? $album->name);

        return [
            'slug' => $album->gallery_slug,
            'title' => ($requested['title'] ?? null) ?: $fallbackTitle,
            'description' => $requested['description'] ?? $fallback['description'] ?? $default['description'] ?? null,
            'translated_languages' => $languages,
        ];
    }

    /**
     * @return array{thumbnail: ?string, original: ?string, alt: string, width: ?int, height: ?int}
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    private function photoData(?GalleryPhoto $photo, MediaAlbum $album, bool $preview = false): array
    {
        $asset = $photo?->asset;
        $assetUrl = function (string $variant) use ($asset, $preview, $album): ?string {
            if ($asset === null) {
                return null;
            }
            $parameters = ['asset' => $asset->uuid, 'variant' => $variant];

            return $preview ? route('admin.gallery.asset', $parameters)
                : route('gallery.image', ['album' => $album->gallery_slug, ...$parameters]);
        };

        return [
            'thumbnail' => $assetUrl('thumbnail'),
            'original' => $assetUrl('original'),
            'alt' => $photo?->getAltText($this->locales->default()) ?? __('Gallery photo'),
            'width' => $asset?->width,
            'height' => $asset?->height,
        ];
    }
}
