<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ContentPublicConfiguration
{
    private const int MIN_PUBLIC_POSTS = 1;

    private const int MAX_PUBLIC_POSTS = 25;

    private const int MIN_FEATURED_BODY_CHARACTERS = 80;

    private const int MAX_FEATURED_BODY_CHARACTERS = 5000;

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
     * Return the maximum number of body characters shown for the featured homepage news preview.
     */
    public function homepageFeaturedBodyLimit(): int
    {
        return $this->normalizedInteger(
            'content.public.homepage_featured_body_limit',
            600,
            self::MIN_FEATURED_BODY_CHARACTERS,
            self::MAX_FEATURED_BODY_CHARACTERS,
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
