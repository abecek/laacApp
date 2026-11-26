<?php

declare(strict_types=1);

namespace App\Application\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Throwable;

final readonly class ContentHtmlSanitizer
{
    private HtmlSanitizer $sanitizer;

    public function __construct(
        ContentHtmlPolicy $policy,
        private ContentMediaHtmlNormalizer $mediaHtmlNormalizer,
    ) {
        $config = new HtmlSanitizerConfig;

        foreach ($policy->elementAttributes() as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        $config = $config
            ->allowAttribute('style', ContentTextAlignStyleSanitizer::ELEMENTS)
            ->withAttributeSanitizer(new ContentTextAlignStyleSanitizer)
            ->withAttributeSanitizer(new ContentTableAttributeSanitizer)
            ->allowRelativeLinks()
            ->allowLinkSchemes($policy->linkSchemes())
            ->allowMediaSchemes($policy->imageSchemes())
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength($policy->maxInputLength());

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Normalize untrusted editor HTML before it reaches storage or a public response.
     *
     * @throws Throwable
     */
    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $sanitized = trim($this->mediaHtmlNormalizer->normalize($this->sanitizer->sanitize($html)));

        return $sanitized === '' ? null : $sanitized;
    }
}
