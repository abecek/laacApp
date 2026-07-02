<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Content\PublicPostType;
use App\Models\Content\ContentPost;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicContentPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_news_index_route_lists_only_published_news(): void
    {
        $this->withoutVite();

        $this->createPublicPost(PublicPostType::News, 'Published news', 'published-news');
        $this->createPublicPost(PublicPostType::News, 'Draft news', 'draft-news', ContentPost::STATUS_DRAFT);
        $this->createPublicPost(PublicPostType::Changelog, 'Published changelog', 'published-changelog');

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
            PublicPostType::News,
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

        $this->createPublicPost(PublicPostType::News, 'Linked news', 'linked-news');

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

        $this->createPublicPost(PublicPostType::News, 'Fallback news', 'fallback-news');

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

        $this->createPublicPost(PublicPostType::News, 'Draft news', 'draft-news', ContentPost::STATUS_DRAFT);
        $this->createPublicPost(PublicPostType::News, 'Future news', 'future-news', publishedAt: now()->addDay());
        $this->createPublicPost(PublicPostType::Changelog, 'Changelog entry', 'changelog-entry');

        $this->get(route('news.show', 'draft-news'))->assertNotFound();
        $this->get(route('news.show', 'future-news'))->assertNotFound();
        $this->get(route('news.show', 'missing-news'))->assertNotFound();
        $this->get(route('news.show', 'changelog-entry'))->assertNotFound();
    }

    public function test_changelog_index_route_lists_only_published_changelog_entries(): void
    {
        $this->withoutVite();

        $this->createPublicPost(PublicPostType::Changelog, 'Published changelog', 'published-changelog');
        $this->createPublicPost(PublicPostType::Changelog, 'Draft changelog', 'draft-changelog', ContentPost::STATUS_DRAFT);
        $this->createPublicPost(PublicPostType::News, 'Published news', 'published-news');

        $response = $this->get(route('changelog.index'));

        $response->assertOk();
        $response->assertSee('Published changelog');
        $response->assertDontSee('Draft changelog');
        $response->assertDontSee('Published news');
    }

    public function test_changelog_show_route_renders_published_entry_and_rejects_wrong_type(): void
    {
        $this->withoutVite();

        $this->createPublicPost(PublicPostType::Changelog, 'Visible changelog', 'visible-changelog');
        $this->createPublicPost(PublicPostType::News, 'Visible news', 'visible-news');

        $response = $this->get(route('changelog.show', 'visible-changelog'));

        $response->assertOk();
        $response->assertSee('Visible changelog');

        $this->get(route('changelog.show', 'visible-news'))->assertNotFound();
    }

    public function test_changelog_show_route_uses_generic_back_link_with_previous_local_url(): void
    {
        $this->withoutVite();

        $this->createPublicPost(PublicPostType::Changelog, 'Linked changelog', 'linked-changelog');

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

        $this->createPublicPost(PublicPostType::Changelog, 'Fallback changelog', 'fallback-changelog');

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

    /**
     * Create a public content record with safe defaults for route-level read tests.
     */
    private function createPublicPost(
        PublicPostType $postType,
        string $title,
        string $slug,
        string $status = ContentPost::STATUS_PUBLISHED,
        ?string $body = 'Plain text body.',
        ?CarbonInterface $publishedAt = null,
    ): ContentPost {
        $publishedAt ??= now()->subHour();

        /** @var ContentPost $contentPost */
        $contentPost = ContentPost::query()->create([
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
