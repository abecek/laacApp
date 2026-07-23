<?php

declare(strict_types=1);

namespace App\Application\Auth;

final class PublicNicknameNormalizer
{
    /**
     * Produce the canonical public nickname used by validation, uniqueness checks, and persistence.
     */
    public function normalize(string $nickname): string
    {
        $nickname = trim($nickname);

        if ($nickname === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($nickname, 0, 1)).mb_substr($nickname, 1);
    }
}
