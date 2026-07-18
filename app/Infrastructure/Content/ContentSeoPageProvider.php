<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Content\ContentType;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Carbon\CarbonImmutable;
use LogicException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ContentSeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private ContentEntry $contentEntry,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
    ) {}

    public function indexablePages(): iterable
    {
        $entries = $this->contentEntry->newQuery()
            ->with('translations')
            ->effectivelyPublished()
            ->whereIn('type', [ContentType::News->value, ContentType::Changelog->value])
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            $translations = $entry->translations
                ->filter(fn (ContentEntryTranslation $translation): bool => $translation->is_indexable
                    && $this->locales->supports($translation->locale));
            $alternates = [];

            foreach ($translations as $translation) {
                $alternates[$translation->locale] = $this->urls->forRoute(
                    $this->routeName($entry),
                    ['slug' => $translation->slug],
                    $translation->locale,
                );
            }

            foreach ($translations as $translation) {
                yield new SeoPageData(
                    source: 'content',
                    sourceId: (string) $entry->getKey(),
                    locale: $translation->locale,
                    canonicalUrl: $alternates[$translation->locale],
                    alternates: $alternates,
                    seoTitle: (string) ($translation->seo_title ?: $translation->title),
                    metaDescription: $translation->meta_description ?: $translation->excerpt,
                    lastModifiedAt: max(
                        CarbonImmutable::instance($entry->updated_at),
                        CarbonImmutable::instance($translation->updated_at),
                    ),
                );
            }
        }
    }

    private function routeName(ContentEntry $entry): string
    {
        return match (ContentType::from((string) $entry->getRawOriginal('type'))) {
            ContentType::News => 'news.show',
            ContentType::Changelog => 'changelog.show',
            default => throw new LogicException('Only routed public post types can provide SEO pages.'),
        };
    }
}
