<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content\ContentCategory;
use App\Models\Content\ContentPost;
use Database\Seeders\ContentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_demo_seeder_runs_successfully_in_testing(): void
    {
        $this->seed(ContentDemoSeeder::class);

        $this->assertSame(2, ContentCategory::query()->count());
        $this->assertSame(34, ContentPost::query()->count());
    }

    public function test_content_demo_seeder_is_idempotent(): void
    {
        $this->seed(ContentDemoSeeder::class);
        $this->seed(ContentDemoSeeder::class);

        $this->assertSame(2, ContentCategory::query()->count());
        $this->assertSame(34, ContentPost::query()->count());
    }

    public function test_seeded_news_listing_shows_published_demo_news_only(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $response = $this->get(route('news.index'));

        $response->assertOk();
        $response->assertSee('Welcome to the LAAC demo server');
        $response->assertSee('Client download preparation');
        $response->assertDontSee('Draft news should stay hidden');
        $response->assertDontSee('Future news should stay hidden');
    }

    public function test_seeded_changelog_listing_shows_published_demo_entries_only(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $response = $this->get(route('changelog.index'));

        $response->assertOk();
        $response->assertSee('Initial public content foundation');
        $response->assertSee('Theme resolver integration');
        $response->assertDontSee('Draft changelog should stay hidden');
        $response->assertDontSee('Future changelog should stay hidden');
    }

    public function test_seeded_public_detail_pages_are_available_for_published_demo_posts(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $newsResponse = $this->get(route('news.show', 'welcome-to-the-laac-demo-server'));
        $changelogResponse = $this->get(route('changelog.show', 'initial-public-content-foundation'));

        $newsResponse->assertOk();
        $newsResponse->assertSee('The first demo news post is visible on the homepage and news archive.');

        $changelogResponse->assertOk();
        $changelogResponse->assertSee('Added public news and changelog pages.');
    }

    public function test_first_demo_news_posts_have_long_plain_text_bodies(): void
    {
        $this->seed(ContentDemoSeeder::class);

        /** @var list<ContentPost> $newsPosts */
        $newsPosts = ContentPost::query()
            ->where('type', 'news')
            ->where('status', ContentPost::STATUS_PUBLISHED)
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->all();

        $this->assertCount(8, $newsPosts);

        foreach ($newsPosts as $newsPost) {
            $body = (string) $newsPost->body;
            $lineCount = substr_count($body, "\n") + 1;

            $this->assertGreaterThanOrEqual(40, $lineCount);
        }
    }
}
