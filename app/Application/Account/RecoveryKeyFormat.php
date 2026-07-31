<?php

declare(strict_types=1);

namespace App\Application\Account;

/**
 * Normalize and validate the versioned human-readable recovery-key representation.
 */
final readonly class RecoveryKeyFormat
{
    public const string VERSION_PREFIX = 'RK1';

    public const int MAX_LENGTH = 33;

    public const string PLACEHOLDER = 'RK1-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX';

    /**
     * Browser validation accepts either case because backend normalization converts the value to uppercase.
     */
    public const string HTML_PATTERN = '[Rr][Kk]1-[A-Ha-hJ-Nj-nP-Zp-z2-9]{4}(?:-[A-Ha-hJ-Nj-nP-Zp-z2-9]{4}){5}';

    private const string PATTERN = '/^RK1-[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){5}$/';

    public function normalize(string $recoveryKey): string
    {
        return strtoupper(trim($recoveryKey));
    }

    public function isValid(string $recoveryKey): bool
    {
        return preg_match(self::PATTERN, $recoveryKey) === 1;
    }
}
