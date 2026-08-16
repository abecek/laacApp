<?php

declare(strict_types=1);

namespace App\Application\GameCharacter;

final readonly class PublicCharacterNameNormalizer
{
    /** Normalize user input exactly like the character projection normalizes source names. */
    public function normalize(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return mb_strtolower(is_string($collapsed) ? $collapsed : trim($value));
    }

    /** Escape LIKE metacharacters with a fixed, query-owned escape character. */
    public function escapedPrefix(string $normalized): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $normalized).'%';
    }
}
