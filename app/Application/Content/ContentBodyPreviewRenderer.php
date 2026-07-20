<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Content\Data\ContentBodyPreviewData;
use App\Domain\Content\ContentBodyFormat;
use DOMDocument;
use DOMNode;
use Illuminate\Support\HtmlString;
use Throwable;

final readonly class ContentBodyPreviewRenderer
{
    public function __construct(
        private ContentBodyRenderer $bodyRenderer,
    ) {}

    /**
     * Render a safe preview containing complete top-level content blocks.
     *
     * @throws Throwable
     */
    public function render(?string $body, ContentBodyFormat $format, int $maximumBlocks): ContentBodyPreviewData
    {
        $maximumBlocks = max(1, $maximumBlocks);

        if ($body === null || $body === '') {
            return new ContentBodyPreviewData(new HtmlString(''), false);
        }

        if ($format === ContentBodyFormat::PlainText) {
            return $this->plainTextPreview($body, $maximumBlocks);
        }

        return $this->htmlPreview((string) $this->bodyRenderer->render($body, $format), $maximumBlocks);
    }

    /** @throws Throwable */
    private function plainTextPreview(string $body, int $maximumBlocks): ContentBodyPreviewData
    {
        $blocks = preg_split('/\R\s*\R/u', trim($body)) ?: [];
        $isTruncated = count($blocks) > $maximumBlocks;
        $previewBody = implode("\n\n", array_slice($blocks, 0, $maximumBlocks));

        return new ContentBodyPreviewData(
            $this->bodyRenderer->render($previewBody, ContentBodyFormat::PlainText),
            $isTruncated,
        );
    }

    /** @throws Throwable */
    private function htmlPreview(string $html, int $maximumBlocks): ContentBodyPreviewData
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div data-content-preview-root>'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $root = $document->getElementsByTagName('div')->item(0);

        if (! $loaded || ! $root instanceof DOMNode) {
            return new ContentBodyPreviewData(new HtmlString($html), false);
        }

        $blocks = [];

        foreach ($root->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE && trim((string) $node->textContent) === '') {
                continue;
            }

            $blocks[] = $node;
        }

        $previewHtml = '';

        foreach (array_slice($blocks, 0, $maximumBlocks) as $block) {
            $previewHtml .= $document->saveHTML($block) ?: '';
        }

        return new ContentBodyPreviewData(
            new HtmlString($previewHtml),
            count($blocks) > $maximumBlocks,
        );
    }
}
