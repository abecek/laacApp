<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Content\ContentCategory;
use App\Models\Content\ContentCategoryTranslation;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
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
        $this->assertSame(34, ContentEntry::query()->whereNull('system_key')->count());
        $this->assertSame(6, ContentCategoryTranslation::query()->count());
        $this->assertSame(38, ContentEntryTranslation::query()
            ->whereHas('entry', fn ($query) => $query->whereNull('system_key'))->count());
    }

    public function test_content_demo_seeder_is_idempotent(): void
    {
        $this->seed(ContentDemoSeeder::class);
        $this->seed(ContentDemoSeeder::class);

        $this->assertSame(2, ContentCategory::query()->count());
        $this->assertSame(34, ContentEntry::query()->whereNull('system_key')->count());
        $this->assertSame(6, ContentCategoryTranslation::query()->count());
        $this->assertSame(38, ContentEntryTranslation::query()
            ->whereHas('entry', fn ($query) => $query->whereNull('system_key'))->count());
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

    public function test_seeded_featured_content_has_real_polish_and_brazilian_routes(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $this->get('/pl/news/witaj-na-demonstracyjnym-serwerze-laac')
            ->assertOk()
            ->assertSee('Witaj na demonstracyjnym serwerze LAAC')
            ->assertSee('Ta polska wersja pozwala sprawdzić lokalny slug')
            ->assertSee('Ogłoszenia');

        $this->get('/br/changelog/fundacao-inicial-do-conteudo-publico')
            ->assertOk()
            ->assertSee('Fundação inicial do conteúdo público')
            ->assertSee('O conteúdo continua sendo renderizado com segurança')
            ->assertSee('Atualizações do servidor');
    }

    public function test_seeded_content_language_switcher_uses_each_translations_real_slug(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $this->get('/news/welcome-to-the-laac-demo-server')
            ->assertOk()
            ->assertSee('value="/pl/news/witaj-na-demonstracyjnym-serwerze-laac"', false)
            ->assertSee('value="/br/news/bem-vindo-ao-servidor-de-demonstracao-laac"', false)
            ->assertSee(
                'hreflang="pl" href="https://laac.test/pl/news/witaj-na-demonstracyjnym-serwerze-laac"',
                false,
            )
            ->assertSee(
                'hreflang="pt-BR" href="https://laac.test/br/news/bem-vindo-ao-servidor-de-demonstracao-laac"',
                false,
            );
    }

    public function test_cross_locale_content_slug_redirects_to_the_active_locales_canonical_slug(): void
    {
        $this->seed(ContentDemoSeeder::class);

        $this->get('/pl/news/welcome-to-the-laac-demo-server')
            ->assertMovedPermanently()
            ->assertRedirect('https://laac.test/pl/news/witaj-na-demonstracyjnym-serwerze-laac');

        $this->get('/changelog/poczatkowy-fundament-publicznych-tresci')
            ->assertMovedPermanently()
            ->assertRedirect('https://laac.test/changelog/initial-public-content-foundation');
    }

    public function test_seeded_english_only_content_still_exercises_localized_fallback(): void
    {
        $this->withoutVite();
        $this->seed(ContentDemoSeeder::class);

        $this->get('/pl/news/client-download-preparation')
            ->assertOk()
            ->assertSee('Client download preparation')
            ->assertSee('Announcements')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee(
                'rel="canonical" href="https://laac.test/news/client-download-preparation"',
                false,
            )
            ->assertDontSee('hreflang="pl"', false);
    }

    public function test_first_demo_news_posts_have_long_plain_text_bodies(): void
    {
        $this->seed(ContentDemoSeeder::class);

        /** @var list<ContentEntry> $newsPosts */
        $newsPosts = ContentEntry::query()
            ->where('type', 'news')
            ->where('status', ContentEntry::STATUS_PUBLISHED)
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
