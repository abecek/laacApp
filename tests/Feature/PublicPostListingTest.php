<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\ListPublicPosts;
use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPostListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_only_published_news_posts(): void
    {
        ContentPost::query()->create([
            'type' => PublicPostType::News,
            'status' => ContentPost::STATUS_PUBLISHED,
            'title' => 'Visible news',
            'slug' => 'visible-news',
            'excerpt' => 'Visible news excerpt.',
            'published_at' => now()->subHour(),
        ]);

        ContentPost::query()->create([
            'type' => PublicPostType::News,
            'status' => ContentPost::STATUS_DRAFT,
            'title' => 'Draft news',
            'slug' => 'draft-news',
            'published_at' => now()->subHour(),
        ]);

        ContentPost::query()->create([
            'type' => PublicPostType::Changelog,
            'status' => ContentPost::STATUS_PUBLISHED,
            'title' => 'Visible changelog',
            'slug' => 'visible-changelog',
            'published_at' => now()->subHour(),
        ]);

        $listPublicPosts = $this->app->make(ListPublicPosts::class);
        $newsPosts = $listPublicPosts->publishedNews();

        $this->assertSame(1, $newsPosts->total());
        $this->assertSame('Visible news', $newsPosts->items()[0]->title);
    }

    public function test_it_paginates_public_news_posts(): void
    {
        foreach (range(1, 3) as $postNumber) {
            ContentPost::query()->create([
                'type' => PublicPostType::News,
                'status' => ContentPost::STATUS_PUBLISHED,
                'title' => 'News '.$postNumber,
                'slug' => 'news-'.$postNumber,
                'published_at' => now()->subMinutes($postNumber),
            ]);
        }

        $listPublicPosts = $this->app->make(ListPublicPosts::class);
        $newsPosts = $listPublicPosts->publishedNews(perPage: 2);

        $this->assertSame(3, $newsPosts->total());
        $this->assertCount(2, $newsPosts->items());
    }
}
