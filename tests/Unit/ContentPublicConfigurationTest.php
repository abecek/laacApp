<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentPublicConfiguration;
use Tests\TestCase;

class ContentPublicConfigurationTest extends TestCase
{
    public function test_it_returns_default_public_content_limits(): void
    {
        $contentPublicConfiguration = $this->app->make(ContentPublicConfiguration::class);

        $this->assertSame(5, $contentPublicConfiguration->homepageNewsLimit());
        $this->assertSame(600, $contentPublicConfiguration->homepageFeaturedBodyLimit());
        $this->assertSame(10, $contentPublicConfiguration->newsPerPage());
        $this->assertSame(10, $contentPublicConfiguration->changelogPerPage());
    }

    public function test_it_clamps_too_small_public_content_limits(): void
    {
        config([
            'content.public.homepage_news_limit' => 0,
            'content.public.homepage_featured_body_limit' => 20,
            'content.public.news_per_page' => -5,
            'content.public.changelog_per_page' => 0,
        ]);

        $contentPublicConfiguration = $this->app->make(ContentPublicConfiguration::class);

        $this->assertSame(1, $contentPublicConfiguration->homepageNewsLimit());
        $this->assertSame(80, $contentPublicConfiguration->homepageFeaturedBodyLimit());
        $this->assertSame(1, $contentPublicConfiguration->newsPerPage());
        $this->assertSame(1, $contentPublicConfiguration->changelogPerPage());
    }

    public function test_it_clamps_too_large_public_content_limits(): void
    {
        config([
            'content.public.homepage_news_limit' => 100,
            'content.public.homepage_featured_body_limit' => 10000,
            'content.public.news_per_page' => 100,
            'content.public.changelog_per_page' => 100,
        ]);

        $contentPublicConfiguration = $this->app->make(ContentPublicConfiguration::class);

        $this->assertSame(25, $contentPublicConfiguration->homepageNewsLimit());
        $this->assertSame(5000, $contentPublicConfiguration->homepageFeaturedBodyLimit());
        $this->assertSame(25, $contentPublicConfiguration->newsPerPage());
        $this->assertSame(25, $contentPublicConfiguration->changelogPerPage());
    }

    public function test_it_uses_defaults_for_invalid_public_content_limits(): void
    {
        config([
            'content.public.homepage_news_limit' => 'invalid',
            'content.public.homepage_featured_body_limit' => 'invalid',
            'content.public.news_per_page' => null,
            'content.public.changelog_per_page' => 'not-a-number',
        ]);

        $contentPublicConfiguration = $this->app->make(ContentPublicConfiguration::class);

        $this->assertSame(5, $contentPublicConfiguration->homepageNewsLimit());
        $this->assertSame(600, $contentPublicConfiguration->homepageFeaturedBodyLimit());
        $this->assertSame(10, $contentPublicConfiguration->newsPerPage());
        $this->assertSame(10, $contentPublicConfiguration->changelogPerPage());
    }
}
