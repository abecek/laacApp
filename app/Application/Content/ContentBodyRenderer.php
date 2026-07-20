<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Domain\Content\ContentBodyFormat;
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
            return new HtmlString($this->htmlSanitizer->sanitize($body) ?? '');
        }

        return new HtmlString(nl2br(e($body)));
    }
}
