<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Content\ContentBodyPreviewRenderer;
use App\Domain\Content\ContentBodyFormat;
use Tests\TestCase;

class ContentBodyPreviewRendererTest extends TestCase
{
    public function test_html_preview_preserves_complete_tables_with_safe_cell_attributes(): void
    {
        $html = '<table style="display:none" onclick="alert(1)"><tbody><tr>'
            .'<th colspan="2" data-colwidth="120,140">Header</th></tr>'
            .'<tr><td rowspan="999" data-colwidth="invalid">First</td><td>Second</td></tr></tbody></table>'
            .'<p>Next block</p>';
        $preview = app(ContentBodyPreviewRenderer::class)->render($html, ContentBodyFormat::Html, 1);
        $rendered = (string) $preview->html;

        $this->assertTrue($preview->isTruncated);
        $this->assertStringContainsString('theme-scrollbar laac-rich-table', $rendered);
        $this->assertStringContainsString('colspan="2" data-colwidth="120,140"', $rendered);
        $this->assertStringContainsString('Second</td></tr></tbody></table>', $rendered);
        $this->assertStringNotContainsString('style=', $rendered);
        $this->assertStringNotContainsString('onclick=', $rendered);
        $this->assertStringNotContainsString('rowspan=', $rendered);
        $this->assertStringNotContainsString('invalid', $rendered);
        $this->assertStringNotContainsString('Next block', $rendered);
    }

    public function test_html_preview_keeps_complete_sanitized_top_level_blocks(): void
    {
        $preview = $this->app->make(ContentBodyPreviewRenderer::class)->render(
            '<h2>First block</h2><p>Second block</p><ul><li>Third block</li></ul><script>alert(1)</script>',
            ContentBodyFormat::Html,
            2,
        );

        $html = (string) $preview->html;

        $this->assertTrue($preview->isTruncated);
        $this->assertSame('<h2>First block</h2><p>Second block</p>', $html);
        $this->assertStringNotContainsString('Third block', $html);
        $this->assertStringNotContainsString('script', $html);
    }

    public function test_plain_text_preview_splits_paragraphs_without_changing_source_body(): void
    {
        $preview = $this->app->make(ContentBodyPreviewRenderer::class)->render(
            "First paragraph.\n\nSecond paragraph.\n\nThird paragraph.",
            ContentBodyFormat::PlainText,
            2,
        );

        $html = (string) $preview->html;

        $this->assertTrue($preview->isTruncated);
        $this->assertStringContainsString('First paragraph.', $html);
        $this->assertStringContainsString('Second paragraph.', $html);
        $this->assertStringNotContainsString('Third paragraph.', $html);
    }
}
