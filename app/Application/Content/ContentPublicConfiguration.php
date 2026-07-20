<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ContentPublicConfiguration
{
    private const int MIN_PUBLIC_POSTS = 1;

    private const int MAX_PUBLIC_POSTS = 25;

    private const int MIN_FEATURED_PREVIEW_BLOCKS = 1;

    private const int MAX_FEATURED_PREVIEW_BLOCKS = 10;

    public function __construct(
        private ConfigRepository $config,
    ) {}

    /**
     * Return the normalized number of latest news posts shown on the homepage.
     */
    public function homepageNewsLimit(): int
    {
        return $this->normalizedInteger(
            'content.public.homepage_news_limit',
            5,
            self::MIN_PUBLIC_POSTS,
            self::MAX_PUBLIC_POSTS,
        );
    }

    /**
     * Return the number of complete body blocks shown in the collapsed featured-news preview.
     */
    public function homepageFeaturedPreviewBlocks(): int
    {
        return $this->normalizedInteger(
            'content.public.homepage_featured_preview_blocks',
            3,
            self::MIN_FEATURED_PREVIEW_BLOCKS,
            self::MAX_FEATURED_PREVIEW_BLOCKS,
        );
    }

    /**
     * Return the normalized page size used by the public news archive.
     */
    public function newsPerPage(): int
    {
        return $this->normalizedInteger('content.public.news_per_page', 10, self::MIN_PUBLIC_POSTS, self::MAX_PUBLIC_POSTS);
    }

    /**
     * Return the normalized page size used by the public changelog archive.
     */
    public function changelogPerPage(): int
    {
        return $this->normalizedInteger('content.public.changelog_per_page', 10, self::MIN_PUBLIC_POSTS, self::MAX_PUBLIC_POSTS);
    }

    /**
     * Normalize public content limits so invalid config cannot leak into paginator queries.
     */
    private function normalizedInteger(string $configKey, int $defaultValue, int $minimumValue, int $maximumValue): int
    {
        $configuredValue = $this->config->get($configKey);

        if (! is_numeric($configuredValue)) {
            return $defaultValue;
        }

        $normalizedValue = (int) $configuredValue;

        return min(max($normalizedValue, $minimumValue), $maximumValue);
    }
}
