<?php

declare(strict_types=1);

namespace App\Application\Content;

final readonly class ContentMediaReferenceExtractor
{
    /** @return list<string> */
    public function fromHtml(?string $html): array
    {
        if ($html === null || $html === '') {
            return [];
        }

        preg_match_all('/<img\b[^>]*\bdata-id\s*=\s*(["\'])(.*?)\1/is', $html, $matches);

        $paths = array_map(
            static fn (string $path): string => html_entity_decode($path, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $matches[2],
        );

        return array_values(array_unique($paths));
    }
}
