<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\PublicPostCategoryData;
use App\Application\Content\Data\PublicPostData;
use App\Application\Content\Data\PublicPostDetailData;
use App\Application\Content\Data\PublicPostLocalizationData;
use App\Application\Content\Data\PublicPostSeoData;
use App\Application\Content\PublicPostReaderInterface;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentType;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentCategoryTranslation;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class EloquentPublicPostReader implements PublicPostReaderInterface
{
    private const int MIN_PER_PAGE = 1;

    private const int MAX_PER_PAGE = 25;

    public function __construct(
        private ContentEntry $contentEntry,
        private PublicLocaleRegistry $locales,
    ) {}

    /** @return LengthAwarePaginator<int, PublicPostData> */
    public function paginatePublished(ContentType $postType, int $perPage): LengthAwarePaginator
    {
        $boundedPerPage = min(max($perPage, self::MIN_PER_PAGE), self::MAX_PER_PAGE);

        /** @var LengthAwarePaginator<int, ContentEntry> $paginator */
        $paginator = $this->contentEntry
            ->newQuery()
            ->with(['translations', 'category.translations'])
            ->where('type', $postType->value)
            ->effectivelyPublished()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($boundedPerPage);

        return $paginator->through(fn (ContentEntry $entry): PublicPostData => $this->mapPost($entry));
    }

    public function findPublishedBySlug(ContentType $postType, string $slug): ?PublicPostDetailData
    {
        /** @var Collection<int, ContentEntry> $entries */
        $entries = $this->contentEntry
            ->newQuery()
            ->with(['translations', 'category.translations'])
            ->where('type', $postType->value)
            ->effectivelyPublished()
            ->whereHas('translations', fn ($query) => $query
                ->where('route_scope', $postType->value)
                ->where('slug', $slug))
            ->get();

        $routeCandidates = [];

        foreach ($entries as $entry) {
            $post = $this->mapPostDetail($entry);

            if ($post->slug === $slug) {
                return $post;
            }

            $routeCandidates[] = $post;
        }

        return count($routeCandidates) === 1 ? $routeCandidates[0] : null;
    }

    private function mapPost(ContentEntry $entry): PublicPostData
    {
        [$translation, $requestedLocale, $resolvedLocale] = $this->resolveTranslation($entry);

        return new PublicPostData(
            id: (int) $entry->id,
            type: $this->resolveEntryType($entry),
            title: $translation->title,
            slug: $translation->slug,
            excerpt: $translation->excerpt,
            body: $translation->body,
            publishedAt: $this->immutableDate($entry->published_at),
            category: $entry->category instanceof ContentCategory
                ? $this->mapCategory($entry->category, $resolvedLocale)
                : null,
            localization: new PublicPostLocalizationData(
                bodyFormat: $this->resolveBodyFormat($translation),
                requestedLocale: $requestedLocale,
                resolvedLocale: $resolvedLocale,
                isFallback: $requestedLocale !== $resolvedLocale,
                availableSlugs: $this->availableSlugs($entry),
                indexableSlugs: $this->availableSlugs($entry, true),
                seo: new PublicPostSeoData(
                    title: $translation->seo_title,
                    description: $translation->meta_description,
                    isIndexable: (bool) $translation->is_indexable,
                    translationUpdatedAt: $this->immutableDate($translation->updated_at) ?? CarbonImmutable::now(),
                ),
            ),
        );
    }

    /** Map a resolved CMS entry using the existing locale fallback. */
    public function mapPostDetail(ContentEntry $entry): PublicPostDetailData
    {
        $post = $this->mapPost($entry);

        return new PublicPostDetailData(
            id: $post->id,
            type: $post->type,
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            body: $post->body,
            publishedAt: $post->publishedAt,
            category: $post->category,
            localization: $post->localization,
        );
    }

    /** @return array{ContentEntryTranslation, string, string} */
    private function resolveTranslation(ContentEntry $entry): array
    {
        $requestedLocale = $this->activeLocale();
        $candidateLocales = array_unique([
            $requestedLocale,
            (string) $entry->base_locale,
            $this->locales->fallback(),
        ]);

        foreach ($candidateLocales as $candidateLocale) {
            $translation = $entry->translations->firstWhere('locale', $candidateLocale);

            if ($translation instanceof ContentEntryTranslation) {
                return [$translation, $requestedLocale, $candidateLocale];
            }
        }

        throw new InvalidArgumentException(
            "Content entry [{$entry->getKey()}] has no resolvable translation."
        );
    }

    private function mapCategory(ContentCategory $category, string $resolvedLocale): ?PublicPostCategoryData
    {
        $translation = $category->translations->firstWhere('locale', $resolvedLocale)
            ?? $category->translations->firstWhere('locale', 'en');

        if (! $translation instanceof ContentCategoryTranslation) {
            return null;
        }

        return new PublicPostCategoryData(
            id: (int) $category->id,
            type: $this->resolveCategoryType($category),
            title: $translation->title,
            slug: $translation->slug,
        );
    }

    /** @return array<string, string> */
    private function availableSlugs(ContentEntry $entry, ?bool $indexable = null): array
    {
        return $entry->translations
            ->filter(fn (ContentEntryTranslation $translation): bool => $this->locales->supports($translation->locale))
            ->when(
                $indexable !== null,
                fn ($translations) => $translations->filter(
                    fn (ContentEntryTranslation $translation): bool => $translation->is_indexable === $indexable
                ),
            )
            ->mapWithKeys(fn (ContentEntryTranslation $translation): array => [
                $translation->locale => $translation->slug,
            ])
            ->all();
    }

    private function resolveEntryType(ContentEntry $entry): ContentType
    {
        return $this->mapContentType((string) $entry->getRawOriginal('type'));
    }

    private function resolveCategoryType(ContentCategory $category): ContentType
    {
        return $this->mapContentType((string) $category->getRawOriginal('type'));
    }

    private function resolveBodyFormat(ContentEntryTranslation $translation): ContentBodyFormat
    {
        return ContentBodyFormat::from((string) $translation->getRawOriginal('body_format'));
    }

    private function immutableDate(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof CarbonImmutable) {
            return $value;
        }

        if ($value instanceof CarbonInterface) {
            return new CarbonImmutable($value->format('Y-m-d H:i:s.u'), $value->getTimezone());
        }

        return null;
    }

    private function mapContentType(string $type): ContentType
    {
        return match ($type) {
            ContentType::News->value => ContentType::News,
            ContentType::Changelog->value => ContentType::Changelog,
            ContentType::Page->value => ContentType::Page,
            default => throw new InvalidArgumentException("Unsupported public content type [{$type}]."),
        };
    }

    private function activeLocale(): string
    {
        $locale = app()->getLocale();

        return $this->locales->supports($locale) ? $locale : $this->locales->default();
    }
}
