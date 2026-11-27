<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\Data\SeoPageData;
use App\Application\Content\SeoPageCatalog;
use App\Application\Content\SeoPageProviderInterface;
use App\Domain\Content\ContentType;
use App\Domain\Content\SeoPageSource;
use App\Models\Content\ContentEntry;
use App\Models\Content\SeoPage;
use Carbon\CarbonImmutable;
use Database\Seeders\AgreementSeeder;
use Database\Seeders\SeoPageSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SitemapGenerationTest extends TestCase
{
    use RefreshDatabase;

    private string $temporaryDirectory;

    private string $sitemapPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporaryDirectory = sys_get_temp_dir().'/laac-sitemap-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryDirectory, 0700, true);
        $this->sitemapPath = $this->temporaryDirectory.'/sitemap.xml';
        config()->set('content.sitemap.output_path', $this->sitemapPath);
        config()->set('content.sitemap.enabled', true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->temporaryDirectory.'/*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if (is_dir($this->temporaryDirectory)) {
            rmdir($this->temporaryDirectory);
        }

        parent::tearDown();
    }

    #[TestWith([false, 26])]
    #[TestWith([true, 29])]
    public function test_command_atomically_generates_localized_sitemap_from_indexable_catalog(
        bool $galleryEnabled,
        int $expectedUrlCount,
    ): void {
        config()->set('gallery.enabled', $galleryEnabled);
        $this->seed(SeoPageSeeder::class);
        $this->seed(AgreementSeeder::class);
        SeoPage::query()->where('key', 'public.news.index')->update(['is_indexable' => false]);
        $published = ContentEntry::factory()->published()->create([
            'title' => 'Sitemap news', 'slug' => 'sitemap-news',
        ]);
        $cmsPage = ContentEntry::factory()->published()->create([
            'type' => ContentType::Page,
            'title' => 'Sitemap page',
            'slug' => 'sitemap-page',
        ]);
        ContentEntry::factory()->draft()->create(['title' => 'Hidden draft', 'slug' => 'hidden-draft']);
        $manual = SeoPage::query()->create([
            'key' => 'public.client-files',
            'source' => SeoPageSource::Manual,
            'route_name' => null,
            'path' => '/client-files',
            'is_active' => true,
            'is_indexable' => true,
        ]);
        $manual->translations()->create([
            'locale' => 'en',
            'seo_title' => 'Downloads',
            'meta_description' => null,
        ]);
        file_put_contents($this->sitemapPath, 'stale sitemap');

        $this->assertSame(0, Artisan::call('seo:sitemap:generate'));
        $this->assertStringContainsString("$expectedUrlCount URLs", Artisan::output());
        $this->assertFileExists($this->sitemapPath);
        $this->assertSame([], glob($this->temporaryDirectory.'/.sitemap-*') ?: []);

        $document = new DOMDocument;
        $this->assertTrue($document->load($this->sitemapPath));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('xhtml', 'http://www.w3.org/1999/xhtml');

        $this->assertSame($expectedUrlCount, $this->queryLength($xpath, '/sm:urlset/sm:url'));
        $this->assertSame($expectedUrlCount, $this->queryLength($xpath, '/sm:urlset/sm:url/sm:lastmod'));
        $locations = [];

        foreach ($xpath->query('/sm:urlset/sm:url/sm:loc') ?: [] as $location) {
            $locations[] = $location->textContent;
        }

        $this->assertContains(url("/news/{$published->slug}"), $locations);
        $this->assertContains(url("/pages/{$cmsPage->slug}"), $locations);
        $this->assertContains(url('/characters'), $locations);
        $this->assertContains(url('/highscores'), $locations);
        $this->assertContains(url('/characters/online'), $locations);
        $this->assertContains(url('/characters/deaths'), $locations);
        foreach (['/gallery', '/pl/gallery', '/br/gallery'] as $path) {
            $this->assertSame($galleryEnabled, in_array(url($path), $locations, true), $path);
        }
        $this->assertNotContains(url('/news'), $locations);
        $this->assertFalse(collect($locations)->contains(
            fn (string $location): bool => str_contains($location, '/hidden-draft'),
        ));
        $this->assertSame(3, $this->queryLength(
            $xpath,
            "/sm:urlset/sm:url/sm:loc[contains(text(), '/client-files')]",
        ));
        $this->assertGreaterThan(0, $this->queryLength(
            $xpath,
            "/sm:urlset/sm:url/xhtml:link[@hreflang='pt-BR']",
        ));
        $this->assertGreaterThan(0, $this->queryLength(
            $xpath,
            "/sm:urlset/sm:url/xhtml:link[@hreflang='x-default']",
        ));
    }

    public function test_generation_failure_keeps_previous_sitemap_unchanged(): void
    {
        file_put_contents($this->sitemapPath, 'previous valid sitemap');
        $provider = new class implements SeoPageProviderInterface
        {
            public function indexablePages(): iterable
            {
                yield new SeoPageData(
                    source: 'test',
                    sourceId: 'external',
                    locale: 'en',
                    canonicalUrl: 'https://attacker.example/page',
                    alternates: ['en' => 'https://attacker.example/page'],
                    seoTitle: 'External',
                    metaDescription: null,
                    lastModifiedAt: CarbonImmutable::now(),
                );
            }
        };
        $this->app->instance(SeoPageCatalog::class, new SeoPageCatalog([$provider]));

        $this->assertSame(1, Artisan::call('seo:sitemap:generate'));
        $this->assertSame('previous valid sitemap', file_get_contents($this->sitemapPath));
        $this->assertStringContainsString('generation failed', strtolower(Artisan::output()));
    }

    public function test_generation_emits_duplicate_canonical_url_only_once(): void
    {
        $canonicalUrl = url('/duplicate');
        $page = new SeoPageData(
            source: 'test',
            sourceId: 'duplicate',
            locale: 'en',
            canonicalUrl: $canonicalUrl,
            alternates: ['en' => $canonicalUrl],
            seoTitle: 'Duplicate',
            metaDescription: null,
            lastModifiedAt: CarbonImmutable::now(),
        );
        $provider = new class($page) implements SeoPageProviderInterface
        {
            public function __construct(private readonly SeoPageData $page) {}

            public function indexablePages(): iterable
            {
                yield $this->page;
                yield $this->page;
            }
        };
        $this->app->instance(SeoPageCatalog::class, new SeoPageCatalog([$provider]));

        $this->assertSame(0, Artisan::call('seo:sitemap:generate'));
        $this->assertStringContainsString('1 URLs (1 duplicates skipped', Artisan::output());

        $document = new DOMDocument;
        $this->assertTrue($document->load($this->sitemapPath));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $this->assertSame(1, $this->queryLength($xpath, '/sm:urlset/sm:url'));
    }

    public function test_robots_exposes_absolute_sitemap_url_only_when_generation_is_enabled(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSeeText('User-agent: *')
            ->assertSeeText('Sitemap: '.config('app.url').'/sitemap.xml');

        config()->set('content.sitemap.enabled', false);

        $this->get('/robots.txt')
            ->assertOk()
            ->assertDontSeeText('Sitemap:');
    }

    /** Return a stable node count while making an invalid XPath expression fail the test explicitly. */
    private function queryLength(DOMXPath $xpath, string $expression): int
    {
        $nodes = $xpath->query($expression);
        $this->assertNotFalse($nodes);

        return $nodes->length;
    }
}
