<?php

declare(strict_types=1);

namespace App\Infrastructure\Content;

use App\Application\Content\Data\PublicPostCategoryData;
use App\Application\Content\Data\PublicPostData;
use App\Application\Content\Data\PublicPostDetailData;
use App\Application\Content\PublicPostReaderInterface;
use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentPost;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

final readonly class EloquentPublicPostReader implements PublicPostReaderInterface
{
    private const int MIN_PER_PAGE = 1;

    private const int MAX_PER_PAGE = 25;

    public function __construct(
        private ContentPost $contentPost,
    ) {}

    /**
     * Read published posts from the app database and map them away from Eloquent.
     *
     * @return LengthAwarePaginator<int, PublicPostData>
     */
    public function paginatePublished(PublicPostType $postType, int $perPage): LengthAwarePaginator
    {
        $boundedPerPage = min(max($perPage, self::MIN_PER_PAGE), self::MAX_PER_PAGE);

        /** @var LengthAwarePaginator<int, ContentPost> $postPaginator */
        $postPaginator = $this->contentPost
            ->newQuery()
            ->with('category')
            ->where('type', $postType->value)
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($boundedPerPage);

        return $postPaginator->through(fn (ContentPost $post): PublicPostData => $this->mapPost($post));
    }

    /**
     * Read a single published post by slug while preserving type boundaries between news and changelog.
     */
    public function findPublishedBySlug(PublicPostType $postType, string $slug): ?PublicPostDetailData
    {
        /** @var ContentPost|null $post */
        $post = $this->contentPost
            ->newQuery()
            ->with('category')
            ->where('type', $postType->value)
            ->where('slug', $slug)
            ->published()
            ->first();

        if ($post === null) {
            return null;
        }

        return $this->mapPostDetail($post);
    }

    /**
     * Convert a persistence model into the public read DTO consumed by Blade.
     */
    private function mapPost(ContentPost $post): PublicPostData
    {
        $publishedAt = $this->resolvePublishedAt($post);

        return new PublicPostData(
            id: (int) $post->id,
            type: $this->resolvePostType($post),
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            body: $post->body,
            publishedAt: $publishedAt,
            category: $post->category instanceof ContentCategory ? $this->mapCategory($post->category) : null,
        );
    }

    /**
     * Convert a persistence model into the detail DTO used by public show pages.
     */
    private function mapPostDetail(ContentPost $post): PublicPostDetailData
    {
        $publishedAt = $this->resolvePublishedAt($post);

        return new PublicPostDetailData(
            id: (int) $post->id,
            type: $this->resolvePostType($post),
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            body: $post->body,
            publishedAt: $publishedAt,
            category: $post->category instanceof ContentCategory ? $this->mapCategory($post->category) : null,
        );
    }

    /**
     * Keep category data intentionally small for the public listing foundation.
     */
    private function mapCategory(ContentCategory $category): PublicPostCategoryData
    {
        return new PublicPostCategoryData(
            id: (int) $category->id,
            type: $this->resolveCategoryType($category),
            title: $category->title,
            slug: $category->slug,
        );
    }

    /**
     * Normalize the casted post type because static analysis cannot infer Eloquent enum casts.
     */
    private function resolvePostType(ContentPost $post): PublicPostType
    {
        $postType = $post->getAttribute('type');

        if ($postType instanceof PublicPostType) {
            return $postType;
        }

        return $this->mapPublicPostType((string) $postType);
    }

    /**
     * Normalize the casted category type before exposing it through the read DTO.
     */
    private function resolveCategoryType(ContentCategory $category): PublicPostType
    {
        $categoryType = $category->getAttribute('type');

        if ($categoryType instanceof PublicPostType) {
            return $categoryType;
        }

        return $this->mapPublicPostType((string) $categoryType);
    }

    /**
     * Preserve an immutable publication date while tolerating raw model attribute values.
     */
    private function resolvePublishedAt(ContentPost $post): ?CarbonImmutable
    {
        $publishedAt = $post->getAttribute('published_at');

        if ($publishedAt instanceof CarbonImmutable) {
            return $publishedAt;
        }

        if ($publishedAt instanceof CarbonInterface) {
            return new CarbonImmutable($publishedAt->format('Y-m-d H:i:s.u'), $publishedAt->getTimezone());
        }

        return null;
    }

    /**
     * Convert stored type values into the supported public content enum cases.
     */
    private function mapPublicPostType(string $postType): PublicPostType
    {
        return match ($postType) {
            PublicPostType::News->value => PublicPostType::News,
            PublicPostType::Changelog->value => PublicPostType::Changelog,
            default => throw new InvalidArgumentException(sprintf('Unsupported public post type [%s].', $postType)),
        };
    }
}
