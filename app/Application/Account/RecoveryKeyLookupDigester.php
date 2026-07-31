<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\RecoveryKeyLookupDigestData;

/**
 * Derive context-separated HMAC digests without exposing deployment keys to callers.
 */
final readonly class RecoveryKeyLookupDigester
{
    private const string LOOKUP_CONTEXT = 'laac:recovery-key:lookup:v1';

    private const string RATE_LIMIT_CONTEXT = 'laac:recovery-key:rate-limit:v1';

    public function __construct(
        private RecoveryKeyLookupConfiguration $configuration,
    ) {}

    public function current(string $normalizedKey): RecoveryKeyLookupDigestData
    {
        $currentKeyId = $this->configuration->currentKeyId();

        return new RecoveryKeyLookupDigestData(
            keyId: $currentKeyId,
            digest: $this->digest(
                self::LOOKUP_CONTEXT,
                $normalizedKey,
                $this->configuration->keys()[$currentKeyId],
            ),
        );
    }

    /**
     * Derive candidates for the current and previous keys while keeping the current key first.
     *
     * @return list<RecoveryKeyLookupDigestData>
     */
    public function candidates(string $normalizedKey): array
    {
        $currentKeyId = $this->configuration->currentKeyId();
        $keys = $this->configuration->keys();
        $orderedKeyIds = [$currentKeyId, ...array_keys(array_diff_key($keys, [$currentKeyId => true]))];

        return array_map(
            fn (string $keyId): RecoveryKeyLookupDigestData => new RecoveryKeyLookupDigestData(
                keyId: $keyId,
                digest: $this->digest(self::LOOKUP_CONTEXT, $normalizedKey, $keys[$keyId]),
            ),
            $orderedKeyIds,
        );
    }

    /**
     * Build a cache-safe fingerprint distinct from the persistent database lookup digest.
     */
    public function rateLimitFingerprint(string $normalizedKey): string
    {
        $currentKeyId = $this->configuration->currentKeyId();

        return $this->digest(
            self::RATE_LIMIT_CONTEXT,
            $normalizedKey,
            $this->configuration->keys()[$currentKeyId],
        );
    }

    private function digest(string $context, string $normalizedKey, string $key): string
    {
        return hash_hmac('sha256', $context."\0".$normalizedKey, $key);
    }
}
