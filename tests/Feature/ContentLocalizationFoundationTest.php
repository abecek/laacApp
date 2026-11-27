<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\SeoPageCatalog;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use App\Infrastructure\Content\EloquentPublicPostReader;
use App\Models\Content\ContentEntry;
use App\Models\Content\SeoPage;
use Database\Seeders\AgreementSeeder;
use Database\Seeders\SeoPageSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentLocalizationFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_schema_separates_translatable_fields_from_the_entry(): void
    {
        $this->assertTrue(Schema::connection('app')->hasTable('content_entries'));
        $this->assertTrue(Schema::connection('app')->hasTable('content_entry_translations'));
        $this->assertFalse(Schema::connection('app')->hasTable('content_posts'));
        $this->assertFalse(Schema::connection('app')->hasColumn('content_entries', 'title'));
        $this->assertTrue(Schema::connection('app')->hasColumn('content_entry_translations', 'seo_title'));
        $this->assertTrue(Schema::connection('app')->hasColumn('content_entry_translations', 'is_indexable'));
    }

    public function test_reader_uses_requested_translation_and_falls_back_to_base_locale(): void
    {
        $entry = $this->publishedEntry('English title', 'english-slug');
        $entry->translations()->create([
            'locale' => 'pl',
            'route_scope' => ContentType::News->value,
            'title' => 'Polski tytuł',
            'slug' => 'polski-slug',
            'excerpt' => 'Polski opis',
            'body' => 'Polska treść',
            'body_format' => ContentBodyFormat::PlainText,
            'is_indexable' => true,
        ]);

        app()->setLocale('pl');
        $polish = app(EloquentPublicPostReader::class)->findPublishedBySlug(ContentType::News, 'polski-slug');

        $this->assertNotNull($polish);
        $this->assertSame('Polski tytuł', $polish->title);
        $this->assertSame('pl', $polish->localization->resolvedLocale);
        $this->assertFalse($polish->localization->isFallback);
        $this->assertSame(
            ['en' => 'english-slug', 'pl' => 'polski-slug'],
            $polish->localization->availableSlugs,
        );

        app()->setLocale('br');
        $fallback = app(EloquentPublicPostReader::class)->findPublishedBySlug(ContentType::News, 'english-slug');

        $this->assertNotNull($fallback);
        $this->assertSame('English title', $fallback->title);
        $this->assertSame('en', $fallback->localization->resolvedLocale);
        $this->assertTrue($fallback->localization->isFallback);
    }

    public function test_due_scheduled_entries_are_visible_but_future_entries_remain_hidden(): void
    {
        $due = $this->publishedEntry('Due scheduled', 'due-scheduled', ContentStatus::Scheduled, now()->subMinute());
        $future = $this->publishedEntry(
            'Future scheduled', 'future-scheduled', ContentStatus::Scheduled, now()->addMinute(),
        );

        $visibleIds = ContentEntry::query()->effectivelyPublished()->pluck('id')->all();

        $this->assertContains($due->id, $visibleIds);
        $this->assertNotContains($future->id, $visibleIds);
    }

    public function test_translation_route_identity_is_unique_per_locale_and_scope(): void
    {
        $this->publishedEntry('First', 'shared-slug');

        $this->expectException(QueryException::class);

        $this->publishedEntry('Second', 'shared-slug');
    }

    public function test_seo_page_seeder_is_idempotent_and_preserves_editorial_overrides(): void
    {
        $this->seed(SeoPageSeeder::class);

        $page = SeoPage::query()->where('key', 'public.news.index')->firstOrFail();
        $page->forceFill(['is_indexable' => false])->save();
        $page->translations()->where('locale', 'pl')->update(['seo_title' => 'Własny tytuł SEO']);

        $this->seed(SeoPageSeeder::class);

        $this->assertSame(8, SeoPage::query()->count());
        $this->assertFalse($page->refresh()->is_indexable);
        $this->assertSame(
            'Własny tytuł SEO',
            $page->translations()->where('locale', 'pl')->value('seo_title'),
        );
    }

    public function test_seo_catalog_exposes_real_indexable_translations_without_fallback_urls(): void
    {
        config()->set('gallery.enabled', false);
        $this->seed(SeoPageSeeder::class);
        $this->seed(AgreementSeeder::class);
        $entry = $this->publishedEntry('English SEO title', 'english-seo');
        $entry->translations()->create([
            'locale' => 'pl',
            'route_scope' => ContentType::News->value,
            'title' => 'Polski SEO title',
            'slug' => 'polski-seo',
            'body_format' => ContentBodyFormat::PlainText,
            'is_indexable' => false,
        ]);

        $catalogPages = collect(app(SeoPageCatalog::class)->indexablePages());
        $systemPages = $catalogPages->where('source', 'system')->values();
        $agreementPages = $catalogPages->where('source', 'agreement')->values();
        $contentPages = $catalogPages->where('source', 'content')->values();

        $this->assertCount(25, $catalogPages);
        $this->assertCount(21, $systemPages);
        $this->assertCount(3, $agreementPages);
        $this->assertCount(1, $contentPages);
        $this->assertSame('en', $contentPages->first()->locale);
        $this->assertSame(['en'], array_keys($contentPages->first()->alternates));
        $this->assertStringEndsWith('/news/english-seo', $contentPages->first()->canonicalUrl);
    }

    private function publishedEntry(
        string $title,
        string $slug,
        ContentStatus $status = ContentStatus::Published,
        mixed $publishedAt = null,
    ): ContentEntry {
        return ContentEntry::query()->create([
            'type' => ContentType::News,
            'status' => $status,
            'base_locale' => 'en',
            'title' => $title,
            'slug' => $slug,
            'excerpt' => "{$title} excerpt",
            'body' => "{$title} body",
            'published_at' => $publishedAt ?? now()->subHour(),
        ]);
    }
}
