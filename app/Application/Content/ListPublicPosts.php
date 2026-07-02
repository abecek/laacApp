<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\PublicPostData;
use App\Domain\Content\PublicPostType;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListPublicPosts
{
    public function __construct(
        private PublicPostReaderInterface $publicPostReader,
    ) {}

    /**
     * List published news for public pages and keep pagination limits outside Blade views.
     *
     * @return LengthAwarePaginator<int, PublicPostData>
     */
    public function publishedNews(int $perPage = 5): LengthAwarePaginator
    {
        return $this->publicPostReader->paginatePublished(PublicPostType::News, $perPage);
    }

    /**
     * List published changelog entries for future public teasers and archives.
     *
     * @return LengthAwarePaginator<int, PublicPostData>
     */
    public function publishedChangelog(int $perPage = 5): LengthAwarePaginator
    {
        return $this->publicPostReader->paginatePublished(PublicPostType::Changelog, $perPage);
    }
}
