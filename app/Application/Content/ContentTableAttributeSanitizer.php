<?php

declare(strict_types=1);

namespace App\Application\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** @SuppressWarnings("PHPMD.UnusedFormalParameter") */
final class ContentTableAttributeSanitizer implements AttributeSanitizerInterface
{
    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['th', 'td'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['colspan', 'rowspan', 'colwidth', 'data-colwidth'];
    }

    /** Keep bounded cell spans and Tiptap's comma-separated numeric column widths. */
    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        if ($attribute === 'colwidth' || $attribute === 'data-colwidth') {
            return preg_match('/^\d{1,4}(?:,\d{1,4}){0,99}$/D', $value) === 1 ? $value : null;
        }

        return preg_match('/^(?:[1-9]\d?|100)$/D', $value) === 1 ? $value : null;
    }
}
