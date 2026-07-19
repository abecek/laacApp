<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentMediaConfiguration;
use Tests\TestCase;

class ContentMediaConfigurationTest extends TestCase
{
    public function test_it_returns_safe_content_media_defaults(): void
    {
        $configuration = $this->app->make(ContentMediaConfiguration::class);

        $this->assertTrue($configuration->enabled());
        $this->assertSame('public', $configuration->disk());
        $this->assertSame('content/media', $configuration->directory());
        $this->assertSame(['image/jpeg', 'image/png', 'image/webp'], $configuration->acceptedMimeTypes());
        $this->assertSame(5_120, $configuration->maxFileSizeKilobytes());
        $this->assertFalse($configuration->orphanCleanupEnabled());
        $this->assertSame(86_400, $configuration->orphanGraceSeconds());
        $this->assertSame(100, $configuration->orphanCleanupBatchSize());
    }

    public function test_it_normalizes_unsafe_paths_and_cleanup_limits(): void
    {
        config([
            'content.media.directory' => '../private',
            'content.media.max_file_size_kb' => 99_999,
            'content.media.orphan_cleanup.grace_seconds' => 1,
            'content.media.orphan_cleanup.batch_size' => 0,
        ]);

        $configuration = $this->app->make(ContentMediaConfiguration::class);

        $this->assertSame('content/media', $configuration->directory());
        $this->assertSame(10_240, $configuration->maxFileSizeKilobytes());
        $this->assertSame(3_600, $configuration->orphanGraceSeconds());
        $this->assertSame(1, $configuration->orphanCleanupBatchSize());
        $this->assertTrue($configuration->managesPath('content/media/random.webp'));
        $this->assertFalse($configuration->managesPath('support/attachments/private.webp'));
        $this->assertFalse($configuration->managesPath('content/media/../private.webp'));
    }
}
