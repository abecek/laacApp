<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicPostData;
use App\Domain\Content\PublicPostType;
use Illuminate\Pagination\LengthAwarePaginator;

interface PublicPostReaderInterface
{
    /**
     * Return published public posts for a content type without exposing persistence models to callers.
     *
     * @return LengthAwarePaginator<int, PublicPostData>
     */
    public function paginatePublished(PublicPostType $postType, int $perPage): LengthAwarePaginator;
}
