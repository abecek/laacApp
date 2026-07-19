<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicPostCategoryData;
use App\Application\Content\Data\PublicPostDetailData;
use App\Application\Content\Data\PublicPostLocalizationData;
use App\Application\Content\Data\PublicPostSeoData;
use App\Application\Localization\PublicLocaleRegistry;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentCategoryTranslation;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ContentEntryPreviewFactory
{
    public function __construct(
        private PublicLocaleRegistry $locales,
    ) {}

    public function make(ContentEntry $entry, string $locale): PublicPostDetailData
    {
        if (! $this->locales->supports($locale)) {
            throw new InvalidArgumentException("Unsupported content preview locale [{$locale}].");
        }

        $entry->loadMissing(['translations', 'category.translations']);
        $translation = $entry->translations->firstWhere('locale', $locale);

        if (! $translation instanceof ContentEntryTranslation) {
            throw new InvalidArgumentException("Content entry has no [{$locale}] translation to preview.");
        }

        return new PublicPostDetailData(
            id: (int) $entry->getKey(),
            type: $entry->type,
            title: $translation->title,
            slug: $translation->slug,
            excerpt: $translation->excerpt,
            body: $translation->body,
            publishedAt: $entry->published_at instanceof CarbonImmutable ? $entry->published_at : null,
            category: $this->category($entry->category, $locale),
            localization: new PublicPostLocalizationData(
                bodyFormat: $translation->body_format,
                requestedLocale: $locale,
                resolvedLocale: $locale,
                isFallback: false,
                availableSlugs: $this->slugs($entry->translations),
                indexableSlugs: [],
                seo: new PublicPostSeoData(
                    title: $translation->seo_title,
                    description: $translation->meta_description,
                    isIndexable: false,
                    translationUpdatedAt: CarbonImmutable::instance($translation->updated_at),
                ),
            ),
        );
    }

    private function category(?ContentCategory $category, string $locale): ?PublicPostCategoryData
    {
        if (! $category instanceof ContentCategory) {
            return null;
        }

        $translation = $category->translations->firstWhere('locale', $locale)
            ?? $category->translations->firstWhere('locale', 'en');

        if (! $translation instanceof ContentCategoryTranslation) {
            return null;
        }

        return new PublicPostCategoryData(
            id: (int) $category->getKey(),
            type: $category->type,
            title: $translation->title,
            slug: $translation->slug,
        );
    }

    /**
     * @param  Collection<int, ContentEntryTranslation>  $translations
     * @return array<string, string>
     */
    private function slugs(Collection $translations): array
    {
        return $translations
            ->filter(fn (ContentEntryTranslation $translation): bool => $this->locales->supports($translation->locale))
            ->mapWithKeys(fn (ContentEntryTranslation $translation): array => [
                $translation->locale => $translation->slug,
            ])
            ->all();
    }
}
