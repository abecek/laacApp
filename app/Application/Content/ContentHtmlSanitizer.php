<?php

declare(strict_types=1);

namespace App\Application\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final readonly class ContentHtmlSanitizer
{
    private HtmlSanitizer $sanitizer;

    public function __construct(ContentHtmlPolicy $policy)
    {
        $config = new HtmlSanitizerConfig;

        foreach ($policy->elementAttributes() as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        $config = $config
            ->allowAttribute('style', ContentTextAlignStyleSanitizer::ELEMENTS)
            ->withAttributeSanitizer(new ContentTextAlignStyleSanitizer)
            ->allowRelativeLinks()
            ->allowLinkSchemes($policy->linkSchemes())
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength($policy->maxInputLength());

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
