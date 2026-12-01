<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\ContentMetaDescription;
use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageProviderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Domain\Content\ContentType;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Carbon\CarbonImmutable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ContentSeoPageProvider implements SeoPageProviderInterface
{
    public function __construct(
        private ContentEntry $contentEntry,
        private PublicLocaleRegistry $locales,
        private PublicLocalizedUrlGenerator $urls,
        private ContentMetaDescription $descriptions,
        private ContentPublicConfiguration $content,
    ) {}

    public function indexablePages(): iterable
    {
        $entries = $this->contentEntry->newQuery()
            ->with('translations')
            ->effectivelyPublished()
            ->whereIn('type', $this->indexableTypes())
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
                    $entry->system_key === 'downloads' ? [] : ['slug' => $translation->slug],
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
                    metaDescription: $translation->meta_description
                        ?: $translation->excerpt
                        ?: $this->descriptions->fromBody($translation->body),
                    lastModifiedAt: max(
                        CarbonImmutable::instance($entry->updated_at),
                        CarbonImmutable::instance($translation->updated_at),
                    ),
                );
            }
        }
    }

    /** @return list<string> */
    private function indexableTypes(): array
    {
        $types = [ContentType::News->value, ContentType::Page->value];
        if ($this->content->isChangelogEnabled()) {
            $types[] = ContentType::Changelog->value;
        }

        return $types;
    }

    private function routeName(ContentEntry $entry): string
    {
        if ($entry->system_key === 'downloads') {
            return 'downloads.index';
        }

        return match (ContentType::from((string) $entry->getRawOriginal('type'))) {
            ContentType::News => 'news.show',
            ContentType::Changelog => 'changelog.show',
            ContentType::Page => 'pages.show',
        };
    }
}
