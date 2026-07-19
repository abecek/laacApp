<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\ContentType;
use App\Livewire\Public\Content\ChangelogIndexList;
use App\Livewire\Public\Content\HomepageNewsList;
use App\Livewire\Public\Content\NewsIndexList;
use App\Models\Content\ContentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicContentLivewirePaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_news_pagination_updates_inside_livewire_component(): void
    {
        config(['content.public.homepage_news_limit' => 1]);

        $this->createPublishedPost(ContentType::News, 'Homepage Livewire News One', 'homepage-livewire-news-one', 1);
        $this->createPublishedPost(ContentType::News, 'Homepage Livewire News Two', 'homepage-livewire-news-two', 2);

        Livewire::test(HomepageNewsList::class)
            ->assertSee('Homepage Livewire News One')
            ->assertDontSee('Homepage Livewire News Two')
            ->call('nextPage')
            ->assertSee('Homepage Livewire News Two')
            ->assertDontSee('Homepage Livewire News One');
    }

    public function test_homepage_featured_news_can_expand_body_preview(): void
    {
        config([
            'content.public.homepage_news_limit' => 1,
        ]);

        $this->createPublishedPost(
            ContentType::News,
            'Homepage Featured News',
            'homepage-featured-news',
            1,
            'Visible featured body opening. '.str_repeat('Preview text. ', 5).'Hidden ending after preview limit.',
        );
        $this->createPublishedPost(
            ContentType::News,
            'Second Homepage News',
            'second-homepage-news',
            2,
            'Second page body opening. '.str_repeat('Second preview text. ', 5).'Second hidden ending.',
        );

        Livewire::test(HomepageNewsList::class)
            ->assertSee('Homepage Featured News')
            ->assertSee('See More')
            ->assertSet('isNewsExpanded', false)
            ->call('toggleFeaturedNews')
            ->assertSet('isNewsExpanded', true)
            ->call('toggleFeaturedNews')
            ->assertSet('isNewsExpanded', false)
            ->call('nextPage')
            ->assertSee('Second Homepage News')
            ->assertDontSee('See More');
    }

    public function test_homepage_featured_news_renders_complete_safe_rich_html(): void
    {
        $entry = $this->createPublishedPost(
            ContentType::News,
            'Rich Homepage News',
            'rich-homepage-news',
            1,
            '<h2>Maintenance completed</h2><ul><li>New hunting area</li></ul><script>alert(1)</script>',
        );
        $entry->translations()->update(['body_format' => 'html']);

        Livewire::test(HomepageNewsList::class)
            ->assertSeeHtml('<h2>Maintenance completed</h2>')
            ->assertSeeHtml('<li>New hunting area</li>')
            ->assertDontSee('<script', false)
            ->assertSee('See More');
    }

    public function test_news_archive_pagination_updates_inside_livewire_component(): void
    {
        config(['content.public.news_per_page' => 1]);

        $this->createPublishedPost(ContentType::News, 'News Livewire Page One', 'news-livewire-page-one', 1);
        $this->createPublishedPost(ContentType::News, 'News Livewire Page Two', 'news-livewire-page-two', 2);

        Livewire::test(NewsIndexList::class)
            ->assertSee('News Livewire Page One')
            ->assertDontSee('News Livewire Page Two')
            ->call('nextPage')
            ->assertSee('News Livewire Page Two')
            ->assertDontSee('News Livewire Page One');
    }

    public function test_news_archive_out_of_range_page_shows_safe_pagination_summary(): void
    {
        config(['content.public.news_per_page' => 1]);

        $this->createPublishedPost(ContentType::News, 'News Livewire Page One', 'news-livewire-page-one', 1);
        $this->createPublishedPost(ContentType::News, 'News Livewire Page Two', 'news-livewire-page-two', 2);

        Livewire::withQueryParams(['page' => 56])
            ->test(NewsIndexList::class)
            ->assertSee('No published news is available yet.')
            ->assertSee('Showing')
            ->assertSee('0')
            ->assertSee('of')
            ->assertSee('2')
            ->assertDontSee('Showing to of');
    }

    public function test_changelog_archive_pagination_updates_inside_livewire_component(): void
    {
        config(['content.public.changelog_per_page' => 1]);

        $this->createPublishedPost(
            ContentType::Changelog,
            'Changelog Livewire Page One',
            'changelog-livewire-page-one',
            1,
        );
        $this->createPublishedPost(
            ContentType::Changelog,
            'Changelog Livewire Page Two',
            'changelog-livewire-page-two',
            2,
        );

        Livewire::test(ChangelogIndexList::class)
            ->assertSee('Changelog Livewire Page One')
            ->assertDontSee('Changelog Livewire Page Two')
            ->call('nextPage')
            ->assertSee('Changelog Livewire Page Two')
            ->assertDontSee('Changelog Livewire Page One');
    }

    /**
     * Create a visible post with deterministic ordering for Livewire pagination tests.
     */
    private function createPublishedPost(
        ContentType $postType,
        string $title,
        string $slug,
        int $publishedMinutesAgo,
        string $body = '',
    ): ContentEntry {
        $postBody = $body !== '' ? $body : $title.' body.';

        /** @var ContentEntry $contentPost */
        $contentPost = ContentEntry::query()->create([
            'type' => $postType,
            'status' => ContentEntry::STATUS_PUBLISHED,
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $title.' excerpt.',
            'body' => $postBody,
            'published_at' => now()->subMinutes($publishedMinutesAgo),
        ]);

        return $contentPost;
    }
}
