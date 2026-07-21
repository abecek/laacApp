<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Consent\AgreementKey;
use App\Domain\Content\ContentBodyFormat;
use App\Domain\Content\ContentType;
use App\Models\Consent\Agreement;
use App\Models\Content\ContentEntry;
use Database\Seeders\AgreementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentMediaCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_deletes_only_old_unreferenced_managed_media(): void
    {
        Storage::fake('public');
        config([
            'content.media.disk' => 'public',
            'content.media.directory' => 'content/media',
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
            'content.media.orphan_cleanup.batch_size' => 100,
        ]);
        $entry = ContentEntry::factory()->create();
        $referencedPath = 'content/media/referenced.webp';
        $orphanedPath = 'content/media/orphaned.webp';
        $freshPath = 'content/media/fresh.webp';
        $outsidePath = 'other/unmanaged.webp';
        $entry->translations()->where('locale', 'en')->update([
            'body' => '<p>Body</p><img src="/storage/content/media/referenced.webp" '
                .'data-id="content/media/referenced.webp" alt="Referenced">',
            'body_format' => ContentBodyFormat::Html->value,
        ]);

        foreach ([$referencedPath, $orphanedPath, $freshPath, $outsidePath] as $path) {
            Storage::disk('public')->put($path, 'image');
        }

        touch(Storage::disk('public')->path($referencedPath), now()->subHours(2)->getTimestamp());
        touch(Storage::disk('public')->path($orphanedPath), now()->subHours(2)->getTimestamp());
        touch(Storage::disk('public')->path($outsidePath), now()->subHours(2)->getTimestamp());

        $this->assertSame(0, Artisan::call('content:media:delete-orphans'));

        Storage::disk('public')->assertExists($referencedPath);
        Storage::disk('public')->assertMissing($orphanedPath);
        Storage::disk('public')->assertExists($freshPath);
        Storage::disk('public')->assertExists($outsidePath);
        $this->assertStringContainsString('1 deleted', Artisan::output());
    }

    public function test_soft_deleted_entries_keep_their_referenced_media(): void
    {
        Storage::fake('public');
        config([
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
        ]);
        $path = 'content/media/restorable.png';
        $entry = ContentEntry::factory()->create();
        $entry->translations()->where('locale', 'en')->update([
            'body' => '<img src="/storage/content/media/restorable.png" '
                .'data-id="content/media/restorable.png" alt="Restorable">',
            'body_format' => ContentBodyFormat::Html->value,
        ]);
        $entry->delete();
        Storage::disk('public')->put($path, 'image');
        touch(Storage::disk('public')->path($path), now()->subHours(2)->getTimestamp());

        Artisan::call('content:media:delete-orphans');

        Storage::disk('public')->assertExists($path);
    }

    public function test_cms_pages_protect_managed_media_from_orphan_cleanup(): void
    {
        Storage::fake('public');
        config([
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
        ]);
        $path = 'content/media/about-page.webp';
        $page = ContentEntry::factory()->create(['type' => ContentType::Page]);
        $page->translations()->where('locale', 'en')->update([
            'route_scope' => ContentType::Page->value,
            'body' => '<img src="/storage/content/media/about-page.webp" '
                .'data-id="content/media/about-page.webp" alt="About">',
            'body_format' => ContentBodyFormat::Html->value,
        ]);
        Storage::disk('public')->put($path, 'image');
        touch(Storage::disk('public')->path($path), now()->subHours(2)->getTimestamp());

        Artisan::call('content:media:delete-orphans');

        Storage::disk('public')->assertExists($path);
    }

    public function test_cleanup_is_a_no_op_until_explicitly_enabled(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('content/media/unreferenced.png', 'image');

        Artisan::call('content:media:delete-orphans');

        Storage::disk('public')->assertExists('content/media/unreferenced.png');
        $this->assertStringContainsString('scanned 0 files', Artisan::output());
    }

    public function test_agreement_translations_protect_managed_media_for_future_gallery_aggregation(): void
    {
        Storage::fake('public');
        $this->seed(AgreementSeeder::class);
        config([
            'content.media.orphan_cleanup.enabled' => true,
            'content.media.orphan_cleanup.grace_seconds' => 3_600,
        ]);
        $path = 'content/media/agreement-rules.webp';
        $version = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->firstOrFail()
            ->versions()
            ->firstOrFail();
        $version->translations()->where('locale', 'en')->update([
            'body' => '<p>Rules</p><img src="/storage/content/media/agreement-rules.webp" '
                .'data-id="content/media/agreement-rules.webp" alt="Rules">',
        ]);
        Storage::disk('public')->put($path, 'image');
        touch(Storage::disk('public')->path($path), now()->subHours(2)->getTimestamp());

        Artisan::call('content:media:delete-orphans');

        Storage::disk('public')->assertExists($path);
    }
}
