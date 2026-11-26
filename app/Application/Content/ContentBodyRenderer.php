<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Domain\Content\ContentBodyFormat;
use Dom\HTMLDocument;
use Illuminate\Support\HtmlString;
use Throwable;

final readonly class ContentBodyRenderer
{
    public function __construct(
        private ContentHtmlSanitizer $htmlSanitizer,
    ) {}

    /**
     * Return render-ready markup while keeping both legacy plain text and editor HTML safe.
     *
     * @throws Throwable
     */
    public function render(?string $body, ContentBodyFormat $format): HtmlString
    {
        if ($body === null || $body === '') {
            return new HtmlString('');
        }

        if ($format === ContentBodyFormat::Html) {
            return new HtmlString($this->wrapTables($this->htmlSanitizer->sanitize($body) ?? ''));
        }

        return new HtmlString(nl2br(e($body)));
    }

    /**
     * Add keyboard-accessible scroll containers without storing them in the editor document.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") The PHP DOM parser exposes this operation as a static factory.
     */
    private function wrapTables(string $html): string
    {
        if (! str_contains($html, '<table')) {
            return $html;
        }

        $document = HTMLDocument::createFromString(
            '<!doctype html><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );
        foreach (iterator_to_array($document->getElementsByTagName('table')) as $table) {
            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('class', 'theme-scrollbar laac-rich-table');
            $wrapper->setAttribute('tabindex', '0');
            $wrapper->setAttribute('role', 'region');
            $wrapper->setAttribute('aria-label', __('Scrollable table'));
            $table->parentNode?->insertBefore($wrapper, $table);
            $wrapper->appendChild($table);
        }

        $output = '';
        foreach ($document->body->childNodes as $node) {
            $output .= $document->saveHtml($node);
        }

        return $output;
    }
}
