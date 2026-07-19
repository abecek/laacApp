<?php

declare(strict_types=1);

namespace App\Application\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
final class ContentTextAlignStyleSanitizer implements AttributeSanitizerInterface
{
    public const array ELEMENTS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    private const array ALIGNMENTS = ['start', 'left', 'center', 'right', 'end', 'justify'];

    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return self::ELEMENTS;
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        foreach (explode(';', $value) as $declaration) {
            if (preg_match('/^\s*text-align\s*:\s*([a-z]+)\s*$/i', $declaration, $matches) !== 1) {
                continue;
            }

            $alignment = strtolower($matches[1]);

            return in_array($alignment, self::ALIGNMENTS, true)
                ? "text-align: {$alignment}"
                : null;
        }

        return null;
    }
}
