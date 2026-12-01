<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\ContentType;
use App\Livewire\Public\Content\ChangelogIndexList;
use App\Livewire\Public\Content\HomepageNewsList;
use App\Livewire\Public\Content\NewsIndexList;
use App\Models\Content\ContentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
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
            'content.public.homepage_featured_preview_blocks' => 2,
        ]);

        $this->createPublishedPost(
            ContentType::News,
            'Homepage Featured News',
            'homepage-featured-news',
            1,
            "Visible first featured block.\n\nVisible second featured block.\n\n"
                ."Hidden third featured block.\n\nHidden ending after preview blocks.",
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
            ->assertSee('Visible first featured block.')
            ->assertSee('Visible second featured block.')
            ->assertDontSee('Hidden third featured block.')
            ->assertDontSee('Homepage Featured News excerpt.')
            ->assertSee('Show More')
            ->assertSet('isNewsExpanded', false)
            ->call('toggleFeaturedNews')
            ->assertSet('isNewsExpanded', true)
            ->assertSee('Hidden third featured block.')
            ->assertSee('Hidden ending after preview blocks.')
            ->assertSee('Show Less')
            ->call('toggleFeaturedNews')
            ->assertSet('isNewsExpanded', false)
            ->assertDontSee('Hidden third featured block.')
            ->call('nextPage')
            ->assertSee('Second Homepage News')
            ->assertDontSee('Show More');
    }

    public function test_homepage_and_regular_link_pagination_render_localized_labels(): void
    {
        config(['content.public.homepage_news_limit' => 1]);
        $this->createPublishedPost(ContentType::News, 'News One', 'news-one', 1);
        $this->createPublishedPost(ContentType::News, 'News Two', 'news-two', 2);

        $translations = [
            'pl' => ['Wyniki 1–1 z 2', 'Poprzednia', 'Następna', 'Nawigacja po stronach', 'Przejdź do strony 2'],
            'br' => ['Exibindo de 1 a 1 de 2', 'Anterior', 'Próxima', 'Navegação por páginas', 'Ir para a página 2'],
        ];
        foreach ($translations as $locale => [$summary, $previous, $next, $navigation, $page]) {
            $this->get('/'.$locale)->assertOk()->assertSee($summary)->assertSee($previous)->assertSee($next)
                ->assertSee('aria-label="'.$navigation.'"', false)->assertSee('aria-label="'.$page.'"', false);

            $paginator = new LengthAwarePaginator(['News One'], 2, 1, 1);
            $this->view('themes.main.pagination.simple', [
                'paginator' => $paginator,
                'elements' => [$paginator->getUrlRange(1, 2)],
            ])->assertSee($summary)->assertSee($previous)->assertSee($next)->assertSee($navigation)->assertSee($page);
        }
    }

    public function test_homepage_featured_news_renders_complete_safe_rich_html(): void
    {
        config(['content.public.homepage_featured_preview_blocks' => 2]);
        $entry = $this->createPublishedPost(
            ContentType::News,
            'Rich Homepage News',
            'rich-homepage-news',
            1,
            '<h2>Maintenance completed</h2><p>Servers are online.</p>'
                .'<ul><li>New hunting area</li></ul><p>Hidden rich ending.</p><script>alert(1)</script>',
        );
        $entry->translations()->update(['body_format' => 'html']);

        Livewire::test(HomepageNewsList::class)
            ->assertSeeHtml('<h2>Maintenance completed</h2>')
            ->assertSeeHtml('<p>Servers are online.</p>')
            ->assertDontSee('New hunting area')
            ->assertDontSee('Hidden rich ending.')
            ->assertDontSee('<script', false)
            ->assertSee('Show More')
            ->call('toggleFeaturedNews')
            ->assertSeeHtml('<li>New hunting area</li>')
            ->assertSee('Hidden rich ending.')
            ->assertDontSee('<script', false);
    }

    public function test_short_featured_news_renders_body_without_expand_control(): void
    {
        config(['content.public.homepage_featured_preview_blocks' => 3]);
        $entry = $this->createPublishedPost(
            ContentType::News,
            'Short Homepage News',
            'short-homepage-news',
            1,
            '<h2>Short update</h2><p>Everything fits in the preview.</p>',
        );
        $entry->translations()->update(['body_format' => 'html']);

        Livewire::test(HomepageNewsList::class)
            ->assertSeeHtml('<h2>Short update</h2>')
            ->assertSeeHtml('<p>Everything fits in the preview.</p>')
            ->assertDontSee('Show More')
            ->assertDontSee('Show Less');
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
            ->assertSee('Showing 0 of 2');
    }

    public function test_changelog_archive_pagination_updates_inside_livewire_component(): void
    {
        config(['content.public.changelog_per_page' => 1, 'content.public.changelog_enabled' => true]);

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

        $openArchive = Livewire::test(ChangelogIndexList::class)
            ->assertSee('Changelog Livewire Page One')
            ->assertDontSee('Changelog Livewire Page Two')
            ->call('nextPage')
            ->assertSee('Changelog Livewire Page Two')
            ->assertDontSee('Changelog Livewire Page One');

        config(['content.public.changelog_enabled' => false]);
        $openArchive->call('previousPage')->assertStatus(404);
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
