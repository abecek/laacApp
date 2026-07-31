<?php

declare(strict_types=1);

namespace App\Application\Account;

final readonly class RecoveryKeyGenerator
{
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Generate a human-readable recovery key without visually ambiguous characters.
     */
    public function generate(): string
    {
        $groups = [];

        for ($groupIndex = 0; $groupIndex < 6; $groupIndex++) {
            $groups[] = $this->group();
        }

        return RecoveryKeyFormat::VERSION_PREFIX.'-'.implode('-', $groups);
    }

    /**
     * Generate one four-character recovery key group using cryptographic randomness.
     */
    private function group(): string
    {
        $group = '';
        $maximumIndex = strlen(self::ALPHABET) - 1;

        for ($characterIndex = 0; $characterIndex < 4; $characterIndex++) {
            $group .= self::ALPHABET[random_int(0, $maximumIndex)];
        }

        return $group;
    }
}
