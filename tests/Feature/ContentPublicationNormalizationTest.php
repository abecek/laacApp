<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Content\Events\ContentEntryPublished;
use App\Domain\Content\ContentStatus;
use App\Models\Content\ContentEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ContentPublicationNormalizationTest extends TestCase
{
    use RefreshDatabase;

    private string $contentLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-07-20 12:00:00');
        $this->contentLogPath = storage_path('logs/testing-content-publication.log');
        config([
            'content.publication.enabled' => true,
            'content.publication.batch_size' => 100,
            'logging.channels.content_operations.path' => $this->contentLogPath,
        ]);
        Log::forgetChannel('content_operations');

        if (file_exists($this->contentLogPath)) {
            unlink($this->contentLogPath);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Log::forgetChannel('content_operations');

        if (file_exists($this->contentLogPath)) {
            unlink($this->contentLogPath);
        }

        parent::tearDown();
    }

    public function test_command_publishes_only_due_scheduled_entries_and_logs_the_batch(): void
    {
        Event::fake([ContentEntryPublished::class]);
        $publicationTime = CarbonImmutable::now()->subMinute();
        $due = ContentEntry::factory()->create([
            'status' => ContentStatus::Scheduled,
            'published_at' => $publicationTime,
        ]);
        $future = ContentEntry::factory()->create([
            'status' => ContentStatus::Scheduled,
            'published_at' => CarbonImmutable::now()->addMinute(),
        ]);
        $draft = ContentEntry::factory()->create([
            'status' => ContentStatus::Draft,
            'published_at' => $publicationTime,
        ]);
        $published = ContentEntry::factory()->create([
            'status' => ContentStatus::Published,
            'published_at' => $publicationTime,
        ]);

        $this->assertSame(0, Artisan::call('content:publish-due'));

        $this->assertSame(ContentStatus::Published, $due->refresh()->status);
        $this->assertTrue($publicationTime->equalTo($due->published_at));
        $this->assertSame(ContentStatus::Scheduled, $future->refresh()->status);
        $this->assertSame(ContentStatus::Draft, $draft->refresh()->status);
        $this->assertSame(ContentStatus::Published, $published->refresh()->status);
        $this->assertStringContainsString(
            '1 published, 0 skipped, 0 failed',
            Artisan::output(),
        );

        Event::assertDispatched(
            ContentEntryPublished::class,
            fn (ContentEntryPublished $event): bool => $event->contentEntryId === $due->getKey()
                && $event->publishedAt->equalTo($publicationTime),
        );
        Event::assertDispatchedTimes(ContentEntryPublished::class, 1);

        $logContents = (string) file_get_contents($this->contentLogPath);
        $this->assertStringContainsString('content_publication.due_entry_published', $logContents);
        $this->assertStringContainsString('content_publication.due_batch_finished', $logContents);
        $this->assertStringContainsString('CONTENT_OPERATIONS_LOGGER[pid:', $logContents);
    }

    public function test_command_is_idempotent_and_honors_the_batch_limit(): void
    {
        Event::fake([ContentEntryPublished::class]);
        config()->set('content.publication.batch_size', 1);
        $first = ContentEntry::factory()->create([
            'status' => ContentStatus::Scheduled,
            'published_at' => CarbonImmutable::now()->subMinutes(2),
        ]);
        $second = ContentEntry::factory()->create([
            'status' => ContentStatus::Scheduled,
            'published_at' => CarbonImmutable::now()->subMinute(),
        ]);

        Artisan::call('content:publish-due');

        $this->assertSame(ContentStatus::Published, $first->refresh()->status);
        $this->assertSame(ContentStatus::Scheduled, $second->refresh()->status);

        Artisan::call('content:publish-due');
        Artisan::call('content:publish-due');

        $this->assertSame(ContentStatus::Published, $second->refresh()->status);
        Event::assertDispatchedTimes(ContentEntryPublished::class, 2);
        $this->assertStringContainsString('0 published', Artisan::output());
    }

    public function test_disabled_publication_is_a_logged_no_op(): void
    {
        Event::fake([ContentEntryPublished::class]);
        config()->set('content.publication.enabled', false);
        $due = ContentEntry::factory()->create([
            'status' => ContentStatus::Scheduled,
            'published_at' => CarbonImmutable::now()->subMinute(),
        ]);

        $this->assertSame(0, Artisan::call('content:publish-due'));

        $this->assertSame(ContentStatus::Scheduled, $due->refresh()->status);
        Event::assertNotDispatched(ContentEntryPublished::class);
        $this->assertStringContainsString('processed 0 entries', Artisan::output());
    }
}
