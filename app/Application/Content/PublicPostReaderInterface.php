<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicPostData;
use App\Application\Content\Data\PublicPostDetailData;
use App\Domain\Content\ContentType;
use Illuminate\Pagination\LengthAwarePaginator;

interface PublicPostReaderInterface
{
    /**
     * Return published public posts for a content type without exposing persistence models to callers.
     *
     * @return LengthAwarePaginator<int, PublicPostData>
     */
    public function paginatePublished(ContentType $postType, int $perPage): LengthAwarePaginator;

    /**
     * Find a published post by any real translation slug so callers can canonicalize cross-locale URLs.
     */
    public function findPublishedBySlug(ContentType $postType, string $slug): ?PublicPostDetailData;
}
