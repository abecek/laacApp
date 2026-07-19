<?php

declare(strict_types=1);

namespace App\Application\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final readonly class ContentHtmlSanitizer
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowAttribute('style', ContentTextAlignStyleSanitizer::ELEMENTS)
            ->withAttributeSanitizer(new ContentTextAlignStyleSanitizer)
            ->allowRelativeLinks()
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(500_000);

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Normalize untrusted editor HTML before it reaches storage or a public response.
     */
    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $sanitized = trim($this->sanitizer->sanitize($html));

        return $sanitized === '' ? null : $sanitized;
    }
}
