<?php

declare(strict_types=1);

namespace App\Application\Content;

final readonly class ContentHtmlPolicy
{
    private const int MAX_INPUT_LENGTH = 500_000;

    /** @var array<string, list<string>> */
    private const array ELEMENT_ATTRIBUTES = [
        'p' => [],
        'h1' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'h5' => [],
        'h6' => [],
        'strong' => [],
        'em' => [],
        'u' => [],
        's' => [],
        'a' => ['href', 'target', 'title'],
        'img' => ['src', 'alt', 'title', 'data-id', 'width', 'height', 'loading'],
        'blockquote' => [],
        'code' => [],
        'pre' => [],
        'ul' => [],
        'ol' => ['start'],
        'li' => [],
        'hr' => [],
        'br' => [],
        'table' => [],
        'colgroup' => [],
        'col' => [],
        'thead' => [],
        'tbody' => [],
        'tfoot' => [],
        'tr' => [],
        'th' => ['colspan', 'rowspan', 'colwidth', 'data-colwidth'],
        'td' => ['colspan', 'rowspan', 'colwidth', 'data-colwidth'],
    ];

    /** @return array<string, list<string>> */
    public function elementAttributes(): array
    {
        return self::ELEMENT_ATTRIBUTES;
    }

    /** @return list<string> */
    public function linkSchemes(): array
    {
        return ['https', 'http', 'mailto'];
    }

    /** @return list<string> */
    public function imageSchemes(): array
    {
        return ['https', 'http'];
    }

    public function maxInputLength(): int
    {
        return self::MAX_INPUT_LENGTH;
    }

    /** @return list<string> */
    public function unsupportedElements(string $html): array
    {
        preg_match_all('/<\s*\/?\s*([a-z][a-z0-9-]*)\b/i', $html, $matches);

        $elements = array_map(strtolower(...), $matches[1]);
        $unsupported = array_values(array_diff(array_unique($elements), array_keys(self::ELEMENT_ATTRIBUTES)));
        sort($unsupported);

        return $unsupported;
    }

    public function allowedElementsDescription(): string
    {
        return implode(', ', array_map(
            static fn (string $element): string => "<{$element}>",
            array_keys(self::ELEMENT_ATTRIBUTES),
        ));
    }
}
