<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentCategory;
use App\Models\Content\ContentPost;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_category_factory_creates_a_valid_category(): void
    {
        $contentCategory = ContentCategory::factory()
            ->news()
            ->create([
                'title' => 'Factory News',
                'slug' => 'factory-news',
            ]);

        $this->assertSame('app', $contentCategory->getConnectionName());
        $this->assertSame(PublicPostType::News, $contentCategory->getAttribute('type'));
        $this->assertSame('Factory News', $contentCategory->title);
        $this->assertSame('factory-news', $contentCategory->slug);
    }

    public function test_content_post_factory_creates_a_published_news_post(): void
    {
        $contentPost = ContentPost::factory()
            ->news()
            ->published()
            ->create([
                'title' => 'Factory Published News',
                'slug' => 'factory-published-news',
            ]);

        $this->assertSame('app', $contentPost->getConnectionName());
        $this->assertSame(PublicPostType::News, $contentPost->getAttribute('type'));
        $this->assertSame(ContentPost::STATUS_PUBLISHED, $contentPost->status);
        $this->assertNotNull($contentPost->published_at);
    }

    public function test_content_post_factory_creates_a_draft_post(): void
    {
        $contentPost = ContentPost::factory()
            ->draft()
            ->create([
                'title' => 'Factory Draft News',
                'slug' => 'factory-draft-news',
            ]);

        $this->assertSame(ContentPost::STATUS_DRAFT, $contentPost->status);
        $this->assertNull($contentPost->published_at);
    }

    public function test_content_post_factory_creates_a_future_post(): void
    {
        $contentPost = ContentPost::factory()
            ->futurePublished()
            ->create([
                'title' => 'Factory Future News',
                'slug' => 'factory-future-news',
            ]);

        $this->assertSame(ContentPost::STATUS_PUBLISHED, $contentPost->status);
        $publishedAt = $contentPost->getAttribute('published_at');

        $this->assertInstanceOf(CarbonInterface::class, $publishedAt);
        $this->assertTrue($publishedAt->isFuture());
    }

    public function test_content_post_factory_creates_a_changelog_post(): void
    {
        $contentPost = ContentPost::factory()
            ->changelog()
            ->published()
            ->create([
                'title' => 'Factory Changelog',
                'slug' => 'factory-changelog',
            ]);

        $this->assertSame(PublicPostType::Changelog, $contentPost->getAttribute('type'));
        $this->assertSame(ContentPost::STATUS_PUBLISHED, $contentPost->status);
    }
}
