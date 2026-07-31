<?php

declare(strict_types=1);

namespace App\Application\Account\Data;

/**
 * Carry one deployment-key identifier and its deterministic recovery-key lookup digest.
 */
final readonly class RecoveryKeyLookupDigestData
{
    public function __construct(
        public string $keyId,
        public string $digest,
    ) {}
}
