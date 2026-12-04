<?php

declare(strict_types=1);

namespace App\Application\GameCharacter\Profiles;

final readonly class PublicCharacterNameNormalizer
{
    /** Normalize user input exactly like the character projection normalizes source names. */
    public function normalize(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return mb_strtolower(is_string($collapsed) ? $collapsed : trim($value));
    }

    /** Check that a projected name resolves through the public character profile route. */
    public function isProfileNameRoutable(string $name, string $storedNormalizedName): bool
    {
        $normalized = $this->normalize($name);

        return $normalized !== '' && mb_strlen($normalized) <= 255 && $normalized === $storedNormalizedName
            && ! str_contains($name, '/') && ! in_array($name, ['online', 'deaths'], true);
    }

    /** Escape LIKE metacharacters with a fixed, query-owned escape character. */
    public function escapedPrefix(string $normalized): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $normalized).'%';
    }
}
