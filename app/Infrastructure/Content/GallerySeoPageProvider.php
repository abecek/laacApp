<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\SeoPageData;
use App\Application\Content\GalleryCatalog;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Models\Content\MediaAlbum;
use Carbon\CarbonImmutable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class GallerySeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private GalleryCatalog $gallery,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
    ) {}

    public function indexablePages(): iterable
    {
        if (! $this->gallery->isEnabled()) {
            return;
        }

        $indexUrls = [];
        foreach ($this->locales->codes() as $locale) {
            $indexUrls[$locale] = $this->urls->forRoute('gallery.index', [], $locale);
        }
        $lastChange = $this->gallery->albums()->reorder()->max('updated_at');
        $indexDate = $lastChange === null ? CarbonImmutable::now() : CarbonImmutable::parse((string) $lastChange);
        foreach ($indexUrls as $locale => $url) {
            yield new SeoPageData('gallery', 'index', $locale, $url, $indexUrls, __('Gallery', [], $locale),
                null, $indexDate);
        }

        foreach ($this->gallery->albums()->cursor() as $album) {
            foreach ($this->albumPages($album) as $page) {
                yield $page;
            }
        }
    }

    /** @return iterable<SeoPageData> */
    private function albumPages(MediaAlbum $album): iterable
    {
        $translations = $album->gallery_translations ?? [];
        $urls = [];
        foreach ($this->locales->codes() as $locale) {
            if (filled($translations[$locale]['title'] ?? null)) {
                $urls[$locale] = $this->urls->forRoute('gallery.album', ['album' => $album->gallery_slug], $locale);
            }
        }
        foreach ($urls as $locale => $url) {
            $copy = $this->gallery->albumData($album, $locale);
            yield new SeoPageData('gallery', (string) $album->id, $locale, $url, $urls, $copy['title'],
                $copy['description'], CarbonImmutable::instance($album->updated_at));
        }
    }
}
