<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentMediaConfiguration;
use App\Application\Media\Rules\MaxUploadSize;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Http\UploadedFile;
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
        $this->assertSame(5_242_880, $configuration->maxFileSizeBytes());
        $this->assertFalse($configuration->orphanCleanupEnabled());
        $this->assertSame(86_400, $configuration->orphanGraceSeconds());
        $this->assertSame(100, $configuration->orphanCleanupBatchSize());
    }

    public function test_upload_validation_enforces_the_exact_byte_limit(): void
    {
        $validator = $this->app->make(Factory::class);
        $rules = ['file' => ['file', new MaxUploadSize(2_000)]];
        $allowed = UploadedFile::fake()->createWithContent('allowed.png', str_repeat('x', 2_000));
        $tooLarge = UploadedFile::fake()->createWithContent('too-large.png', str_repeat('x', 2_001));

        $this->assertTrue($validator->make(['file' => $allowed], $rules)->passes());
        $errors = $validator->make(['file' => $tooLarge], $rules)->errors();
        $this->assertStringContainsString('2KB', $errors->first('file'));
    }

    public function test_it_normalizes_unsafe_paths_and_cleanup_limits(): void
    {
        config([
            'content.media.directory' => '../private',
            'content.media.max_file_bytes' => 99_999_000,
            'content.media.orphan_cleanup.grace_seconds' => 1,
            'content.media.orphan_cleanup.batch_size' => 0,
        ]);

        $configuration = $this->app->make(ContentMediaConfiguration::class);

        $this->assertSame('content/media', $configuration->directory());
        $this->assertSame(10_485_760, $configuration->maxFileSizeBytes());
        $this->assertSame(3_600, $configuration->orphanGraceSeconds());
        $this->assertSame(1, $configuration->orphanCleanupBatchSize());
        $this->assertTrue($configuration->managesPath('content/media/random.webp'));
        $this->assertFalse($configuration->managesPath('support/attachments/private.webp'));
        $this->assertFalse($configuration->managesPath('content/media/../private.webp'));
    }
}
