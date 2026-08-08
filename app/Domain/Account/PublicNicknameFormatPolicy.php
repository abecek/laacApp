<?php

declare(strict_types=1);

namespace App\Domain\Account;

/**
 * Single source of truth for the public nickname format.
 *
 * The constraints were previously inlined in registration validation only. Reconstruction import has
 * to answer the same question before it can decide whether a legacy engine account name can become a
 * LAAC identity, so the rule lives here instead of being restated per caller.
 */
final class PublicNicknameFormatPolicy
{
    public const string PATTERN = '/^[A-Za-z0-9_-]+$/';

    public const int MINIMUM_LENGTH = 3;

    public const int MAXIMUM_LENGTH = 32;

    /** Decide whether a nickname can be stored as a public identity without further normalization. */
    public function isValid(string $nickname): bool
    {
        $length = mb_strlen($nickname);

        if ($length < self::MINIMUM_LENGTH || $length > self::MAXIMUM_LENGTH) {
            return false;
        }

        return preg_match(self::PATTERN, $nickname) === 1;
    }
}
