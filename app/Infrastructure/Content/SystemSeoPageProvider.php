<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Models\Content\SeoPage;
use App\Models\Content\SeoPageTranslation;
use Carbon\CarbonImmutable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SystemSeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private SeoPage $seoPage,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
    ) {}

    public function indexablePages(): iterable
    {
        $pages = $this->seoPage->newQuery()
            ->with('translations')
            ->where('is_active', true)
            ->where('is_indexable', true)
            ->whereNotNull('route_name')
            ->orderBy('key')
            ->get();

        foreach ($pages as $page) {
            $alternates = $this->alternates((string) $page->route_name);

            foreach ($this->locales->codes() as $locale) {
                $translation = $page->translations->firstWhere('locale', $locale)
                    ?? $page->translations->firstWhere('locale', $this->locales->fallback());

                if (! $translation instanceof SeoPageTranslation) {
                    continue;
                }

                yield new SeoPageData(
                    source: 'system',
                    sourceId: (string) $page->key,
                    locale: $locale,
                    canonicalUrl: $alternates[$locale],
                    alternates: $alternates,
                    seoTitle: (string) ($translation->seo_title ?: $page->key),
                    metaDescription: $translation->meta_description,
                    lastModifiedAt: max(
                        CarbonImmutable::instance($page->updated_at),
                        CarbonImmutable::instance($translation->updated_at),
                    ),
                );
            }
        }
    }

    /** @return array<string, string> */
    private function alternates(string $routeName): array
    {
        $alternates = [];

        foreach ($this->locales->codes() as $locale) {
            $alternates[$locale] = $this->urls->forRoute($routeName, [], $locale);
        }

        return $alternates;
    }
}
