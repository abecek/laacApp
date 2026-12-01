<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentType;
use App\Models\Content\ContentEntry;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PublicContentPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_news_index_route_lists_only_published_news(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::News, 'Published news', 'published-news');
        $this->createPublicPost(ContentType::News, 'Draft news', 'draft-news', ContentEntry::STATUS_DRAFT);
        $this->createPublicPost(ContentType::Changelog, 'Published changelog', 'published-changelog');

        $response = $this->get(route('news.index'));

        $response->assertOk();
        $response->assertSee('Published news');
        $response->assertDontSee('Draft news');
        $response->assertDontSee('Published changelog');
    }

    public function test_news_show_route_renders_escaped_plain_text_body(): void
    {
        $this->withoutVite();

        $this->createPublicPost(
            ContentType::News,
            'Escaped body news',
            'escaped-body-news',
            body: "<strong>Visible body</strong>\nSecond line",
        );

        $response = $this->get(route('news.show', 'escaped-body-news'));

        $response->assertOk();
        $response->assertSee('Escaped body news');
        $response->assertSee('&lt;strong&gt;Visible body&lt;/strong&gt;', false);
        $response->assertDontSee('<strong>Visible body</strong>', false);
    }

    public function test_news_show_route_uses_generic_back_link_with_previous_local_url(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::News, 'Linked news', 'linked-news');

        $backUrl = route('news.index', ['page' => 3]);
        $response = $this->withHeader('referer', $backUrl)->get(route('news.show', 'linked-news'));

        $response->assertOk();
        $response->assertSee(sprintf('href="%s"', $backUrl), false);
        $response->assertSee('>Back</a>', false);
        $response->assertDontSee('Back to news');
    }

    public function test_news_show_route_falls_back_when_previous_url_is_missing_or_external(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::News, 'Fallback news', 'fallback-news');

        $this->get(route('news.show', 'fallback-news'))
            ->assertOk()
            ->assertSee(sprintf('href="%s"', route('news.index')), false);

        $this->withHeader('referer', 'https://example.com/news?page=5')
            ->get(route('news.show', 'fallback-news'))
            ->assertOk()
            ->assertSee(sprintf('href="%s"', route('news.index')), false);
    }

    public function test_news_show_route_returns_404_for_draft_future_missing_and_wrong_type_posts(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::News, 'Draft news', 'draft-news', ContentEntry::STATUS_DRAFT);
        $this->createPublicPost(ContentType::News, 'Future news', 'future-news', publishedAt: now()->addDay());
        $this->createPublicPost(ContentType::Changelog, 'Changelog entry', 'changelog-entry');

        $this->get(route('news.show', 'draft-news'))->assertNotFound();
        $this->get(route('news.show', 'future-news'))->assertNotFound();
        $this->get(route('news.show', 'missing-news'))->assertNotFound();
        $this->get(route('news.show', 'changelog-entry'))->assertNotFound();
    }

    public function test_changelog_index_route_lists_only_published_changelog_entries(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::Changelog, 'Published changelog', 'published-changelog');
        $this->createPublicPost(ContentType::Changelog, 'Draft changelog', 'draft-changelog', ContentEntry::STATUS_DRAFT);
        $this->createPublicPost(ContentType::News, 'Published news', 'published-news');

        $response = $this->get(route('changelog.index'));

        $response->assertOk();
        $response->assertSee('Published changelog');
        $response->assertDontSee('Draft changelog');
        $response->assertDontSee('Published news');
    }

    public function test_changelog_show_route_renders_published_entry_and_rejects_wrong_type(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::Changelog, 'Visible changelog', 'visible-changelog');
        $this->createPublicPost(ContentType::News, 'Visible news', 'visible-news');

        $response = $this->get(route('changelog.show', 'visible-changelog'));

        $response->assertOk();
        $response->assertSee('Visible changelog');

        $this->get(route('changelog.show', 'visible-news'))->assertNotFound();
    }

    public function test_changelog_show_route_uses_generic_back_link_with_previous_local_url(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::Changelog, 'Linked changelog', 'linked-changelog');

        $backUrl = route('changelog.index', ['page' => 2]);
        $response = $this->withHeader('referer', $backUrl)->get(route('changelog.show', 'linked-changelog'));

        $response->assertOk();
        $response->assertSee(sprintf('href="%s"', $backUrl), false);
        $response->assertSee('>Back</a>', false);
        $response->assertDontSee('Back to changelog');
    }

    public function test_changelog_show_route_falls_back_when_previous_url_is_missing(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::Changelog, 'Fallback changelog', 'fallback-changelog');

        $this->get(route('changelog.show', 'fallback-changelog'))
            ->assertOk()
            ->assertSee(sprintf('href="%s"', route('changelog.index')), false);
    }

    public function test_left_sidebar_links_to_the_changelog_listing(): void
    {
        $this->withoutVite();

        $response = $this->get(route('news.index'));

        $response->assertOk();
        $response->assertSee(route('changelog.index'), false);
    }

    public function test_disabled_changelog_routes_return_404_before_locale_redirects(): void
    {
        $this->withoutVite();
        config(['content.public.changelog_enabled' => false]);
        $this->createPublicPost(ContentType::Changelog, 'Private changelog', 'private-changelog');
        $this->createPublicPost(ContentType::News, 'Published news', 'published-news');

        $this->withCookie('laac_locale', 'pl');
        foreach (['', '/en', '/pl', '/br'] as $prefix) {
            $this->get($prefix.'/changelog')->assertNotFound();
            $this->get($prefix.'/changelog/private-changelog')->assertNotFound()->assertDontSee('Private changelog');
        }

        $this->withHeader('referer', url('/pl/changelog'))->get('/pl/news/published-news')
            ->assertOk()->assertSee('href="'.url('/pl/news').'"', false)
            ->assertDontSee('href="'.url('/pl/changelog').'"', false);
    }

    #[TestWith(['/pl', 'Najnowsze aktualności', 'Brak opublikowanych aktualności.'])]
    #[TestWith(['/br', 'Últimas notícias', 'Nenhuma notícia publicada até o momento.'])]
    public function test_home_and_archives_render_localized_empty_states(
        string $prefix,
        string $homepageHeading,
        string $emptyNews,
    ): void {
        $this->withoutVite();
        config(['content.public.changelog_enabled' => true]);
        $emptyChangelog = $prefix === '/pl'
            ? 'Brak opublikowanych wpisów na liście zmian.'
            : 'Nenhuma alteração publicada até o momento.';

        $this->get($prefix)->assertOk()->assertSee($homepageHeading)->assertSee($emptyNews);
        $this->get($prefix.'/news')->assertOk()->assertSee($emptyNews)
            ->assertDontSee('Published news entries from the public content service.');
        $this->get($prefix.'/changelog')->assertOk()->assertSee($emptyChangelog)
            ->assertDontSee('Published changelog entries from the public content service.');
    }

    public function test_cms_page_route_renders_only_published_page_content(): void
    {
        $this->withoutVite();

        $this->createPublicPost(ContentType::Page, 'About LAAC', 'about-laac', body: '<b>Safe text</b>');
        $this->createPublicPost(
            ContentType::Page,
            'Draft page',
            'draft-page',
            ContentEntry::STATUS_DRAFT,
        );

        $this->get(route('pages.show', 'about-laac'))
            ->assertOk()
            ->assertSee('About LAAC')
            ->assertSee('&lt;b&gt;Safe text&lt;/b&gt;', false)
            ->assertDontSee('<b>Safe text</b>', false);

        $this->get(route('pages.show', 'draft-page'))->assertNotFound();
        $this->get(route('pages.show', 'missing-page'))->assertNotFound();
    }

    public function test_cms_page_uses_localized_slugs_and_derives_missing_seo_description_from_body(): void
    {
        $this->withoutVite();
        $page = $this->createPublicPost(
            ContentType::Page,
            'About LAAC',
            'about-laac',
            body: '<p>Learn more about this server and its community.</p>',
        );
        $page->translations()->where('locale', 'en')->update([
            'excerpt' => null,
            'body_format' => ContentBodyFormat::Html->value,
        ]);
        $page->translations()->create([
            'locale' => 'pl',
            'route_scope' => ContentType::Page->value,
            'title' => 'O LAAC',
            'slug' => 'o-laac',
            'body' => '<p>Dowiedz się więcej o tym serwerze.</p>',
            'body_format' => ContentBodyFormat::Html,
            'is_indexable' => true,
        ]);

        $this->get(route('localized.pages.show', ['locale' => 'pl', 'slug' => 'o-laac']))
            ->assertOk()
            ->assertSee('O LAAC')
            ->assertSee('<meta name="description" content="Dowiedz się więcej o tym serwerze.">', false)
            ->assertSee(route('localized.pages.show', ['locale' => 'pl', 'slug' => 'o-laac']), false)
            ->assertSee(route('pages.show', ['slug' => 'about-laac']), false);
    }

    /**
     * Create a public content record with safe defaults for route-level read tests.
     */
    private function createPublicPost(
        ContentType $postType,
        string $title,
        string $slug,
        string $status = ContentEntry::STATUS_PUBLISHED,
        ?string $body = 'Plain text body.',
        ?CarbonInterface $publishedAt = null,
    ): ContentEntry {
        $publishedAt ??= now()->subHour();

        /** @var ContentEntry $contentPost */
        $contentPost = ContentEntry::query()->create([
            'type' => $postType,
            'status' => $status,
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $title.' excerpt.',
            'body' => $body,
            'published_at' => $publishedAt,
        ]);

        return $contentPost;
    }
}
