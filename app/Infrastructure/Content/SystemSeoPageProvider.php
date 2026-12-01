<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Content\SeoPageSource;
use App\Models\Content\SeoPage;
use App\Models\Content\SeoPageTranslation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\UrlGenerator;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class SystemSeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private SeoPage $seoPage,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
        private UrlGenerator $baseUrls,
        private ContentPublicConfiguration $content,
    ) {}

    public function indexablePages(): iterable
    {
        $pages = $this->seoPage->newQuery()
            ->with('translations')
            ->where('is_active', true)
            ->where('is_indexable', true)
            ->where('key', '!=', 'public.server-rules')
            ->where(fn (Builder $query) => $query->whereNull('path')->orWhere('path', '!=', '/downloads'))
            ->where(function (Builder $query): void {
                $query->whereNotNull('route_name')->orWhereNotNull('path');
            })
            ->orderBy('key')
            ->get();

        $changelogEnabled = $this->content->isChangelogEnabled();
        foreach ($pages as $page) {
            if (! $changelogEnabled && $this->isChangelogPage($page)) {
                continue;
            }

            $alternates = $this->alternates($page);
            $fallback = $page->translations->firstWhere('locale', $this->locales->fallback());

            foreach ($this->locales->codes() as $locale) {
                $translation = $page->translations->firstWhere('locale', $locale) ?? $fallback;

                if (! $translation instanceof SeoPageTranslation) {
                    continue;
                }

                yield new SeoPageData(
                    source: $page->source->value,
                    sourceId: (string) $page->key,
                    locale: $locale,
                    canonicalUrl: $alternates[$locale],
                    alternates: $alternates,
                    seoTitle: (string) ($translation->seo_title ?: $fallback?->seo_title ?: $page->key),
                    metaDescription: $translation->meta_description ?: $fallback?->meta_description,
                    lastModifiedAt: max(
                        CarbonImmutable::instance($page->updated_at),
                        CarbonImmutable::instance($translation->updated_at),
                    ),
                );
            }
        }
    }

    /** Changelog URLs can be registered as system routes or manual paths. */
    private function isChangelogPage(SeoPage $page): bool
    {
        return $this->content->isChangelogRoute($page->route_name)
            || $this->content->isChangelogPath((string) $page->path);
    }

    /** @return array<string, string> */
    private function alternates(SeoPage $page): array
    {
        $alternates = [];

        foreach ($this->locales->codes() as $locale) {
            if ($page->source === SeoPageSource::System && $page->route_name !== null) {
                $alternates[$locale] = $this->urls->forRoute($page->route_name, [], $locale);

                continue;
            }

            $path = '/'.ltrim((string) $page->path, '/');
            $localizedPath = $this->locales->isDefault($locale) ? $path : "/{$locale}{$path}";
            $alternates[$locale] = $this->baseUrls->to($localizedPath);
        }

        return $alternates;
    }
}
