<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentHtmlSanitizer;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentMediaHtmlNormalizerTest extends TestCase
{
    public function test_sanitization_rebuilds_managed_image_urls_and_removes_unmanaged_images(): void
    {
        Storage::fake('public');
        $html = '<p>Safe</p>'
            .'<img src="javascript:alert(1)" data-id="content/media/managed.webp" alt="Managed">'
            .'<img src="https://tracker.example/pixel.png" alt="External">';

        $sanitized = $this->app->make(ContentHtmlSanitizer::class)->sanitize($html);

        $this->assertIsString($sanitized);
        $this->assertStringContainsString('/storage/content/media/managed.webp', $sanitized);
        $this->assertStringContainsString('data-id="content/media/managed.webp"', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);
        $this->assertStringNotContainsString('tracker.example', $sanitized);
        $this->assertStringNotContainsString('alt="External"', $sanitized);
    }
}
