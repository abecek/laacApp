<?php

declare(strict_types=1);

namespace App\Application\Content;

final class ContentMetaDescription
{
    private const int MAX_LENGTH = 160;

    /** Build a plain-text SEO description from already sanitized content HTML. */
    public function fromBody(?string $body): ?string
    {
        if ($body === null || trim($body) === '') {
            return null;
        }

        $plainText = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainText = preg_replace('/\s+/u', ' ', trim($plainText));

        if (! is_string($plainText) || $plainText === '') {
            return null;
        }

        return mb_substr($plainText, 0, self::MAX_LENGTH);
    }
}
