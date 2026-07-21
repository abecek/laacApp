<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicPostDetailData;
use App\Application\Content\Exceptions\PublicPostNotFoundException;
use App\Domain\Content\ContentType;

final readonly class ShowPublicPost
{
    public function __construct(
        private PublicPostReaderInterface $publicPostReader,
    ) {}

    /**
     * Resolve a published news post for public detail pages or fail with a routable 404 exception.
     */
    public function news(string $slug): PublicPostDetailData
    {
        return $this->findPublishedPost(ContentType::News, $slug);
    }

    /**
     * Resolve a published changelog entry for public detail pages or fail with a routable 404 exception.
     */
    public function changelog(string $slug): PublicPostDetailData
    {
        return $this->findPublishedPost(ContentType::Changelog, $slug);
    }

    /** Resolve one published CMS Page through the same localized public-content reader. */
    public function page(string $slug): PublicPostDetailData
    {
        return $this->findPublishedPost(ContentType::Page, $slug);
    }

    /**
     * Keep not-found decisions in the application layer instead of controllers or Blade views.
     */
    private function findPublishedPost(ContentType $postType, string $slug): PublicPostDetailData
    {
        $publicPost = $this->publicPostReader->findPublishedBySlug($postType, $slug);

        if ($publicPost !== null) {
            return $publicPost;
        }

        throw new PublicPostNotFoundException($postType, $slug);
    }
}
