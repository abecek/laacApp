<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicContentConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_uses_configured_news_limit(): void
    {
        $this->withoutVite();
        config(['content.public.homepage_news_limit' => 1]);

        $this->createPublishedPost(PublicPostType::News, 'Homepage News One', 'homepage-news-one', 1);
        $this->createPublishedPost(PublicPostType::News, 'Homepage News Two', 'homepage-news-two', 2);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Homepage News One');
        $response->assertDontSee('Homepage News Two');
    }

    public function test_news_index_uses_configured_page_size(): void
    {
        $this->withoutVite();
        config(['content.public.news_per_page' => 1]);

        $this->createPublishedPost(PublicPostType::News, 'News Listing One', 'news-listing-one', 1);
        $this->createPublishedPost(PublicPostType::News, 'News Listing Two', 'news-listing-two', 2);

        $response = $this->get(route('news.index'));

        $response->assertOk();
        $response->assertSee('News Listing One');
        $response->assertDontSee('News Listing Two');
    }

    public function test_changelog_index_uses_configured_page_size(): void
    {
        $this->withoutVite();
        config(['content.public.changelog_per_page' => 1]);

        $this->createPublishedPost(PublicPostType::Changelog, 'Changelog Listing One', 'changelog-listing-one', 1);
        $this->createPublishedPost(PublicPostType::Changelog, 'Changelog Listing Two', 'changelog-listing-two', 2);

        $response = $this->get(route('changelog.index'));

        $response->assertOk();
        $response->assertSee('Changelog Listing One');
        $response->assertDontSee('Changelog Listing Two');
    }

    /**
     * Create visible public content with stable timestamps for deterministic listing order.
     */
    private function createPublishedPost(
        PublicPostType $postType,
        string $title,
        string $slug,
        int $publishedMinutesAgo,
    ): ContentPost {
        /** @var ContentPost $contentPost */
        $contentPost = ContentPost::query()->create([
            'type' => $postType,
            'status' => ContentPost::STATUS_PUBLISHED,
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $title.' excerpt.',
            'body' => $title.' body.',
            'published_at' => now()->subMinutes($publishedMinutesAgo),
        ]);

        return $contentPost;
    }
}
