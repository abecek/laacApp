<?php

declare(strict_types=1);

namespace App\Application\Account;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Validate and expose the deployment-owned HMAC keys used for deterministic recovery-key lookup.
 */
final readonly class RecoveryKeyLookupConfiguration
{
    private const int MINIMUM_KEY_BYTES = 32;

    private const int MAXIMUM_KEY_BYTES = 64;

    private const int MAXIMUM_CONFIGURED_KEYS = 3;

    public function __construct(
        private Repository $config,
    ) {}

    public function currentKeyId(): string
    {
        $keyId = trim((string) $this->config->get('accounts.recovery_key.lookup.current_key_id', ''));

        if (preg_match('/^[A-Za-z0-9_-]{1,32}$/', $keyId) !== 1) {
            throw new InvalidArgumentException(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID must contain 1-32 letters, digits,'.
                ' underscores, or dashes.',
            );
        }

        if (! array_key_exists($keyId, $this->keys())) {
            throw new InvalidArgumentException(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID must identify one configured lookup key.',
            );
        }

        return $keyId;
    }

    /**
     * Return decoded lookup keys indexed by their operator-managed identifiers.
     *
     * @return array<string, string>
     */
    public function keys(): array
    {
        return $this->parseKeys((string) $this->config->get('accounts.recovery_key.lookup.keys', ''));
    }

    /** @return array<string, string> */
    public function parseKeys(#[SensitiveParameter] string $configured): array
    {
        $configured = trim($configured);

        if ($configured === '') {
            throw new InvalidArgumentException(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS must contain a deployment-specific HMAC key.',
            );
        }

        $entries = array_values(array_filter(array_map('trim', explode(',', $configured))));

        if (count($entries) > self::MAXIMUM_CONFIGURED_KEYS) {
            throw new InvalidArgumentException('At most three recovery-key lookup keys may be configured.');
        }

        $keys = [];

        foreach ($entries as $entry) {
            [$keyId, $encodedKey] = $this->parseEntry($entry);

            if (array_key_exists($keyId, $keys)) {
                throw new InvalidArgumentException("Recovery-key lookup key ID [{$keyId}] is duplicated.");
            }

            $decodedKey = $this->decodeKey($keyId, $encodedKey);

            if (in_array($decodedKey, $keys, true)) {
                throw new InvalidArgumentException(
                    'Recovery-key lookup key material must not be reused under two IDs.'
                );
            }

            $keys[$keyId] = $decodedKey;
        }

        return $keys;
    }

    /**
     * Validate the complete key ring before an operation relies on it.
     */
    public function ensureIsValid(): void
    {
        $this->currentKeyId();
    }

    /**
     * Split one `key-id:base64:value` entry without treating the encoding marker as a separator.
     *
     * @return array{0: string, 1: string}
     */
    private function parseEntry(string $entry): array
    {
        $separatorPosition = strpos($entry, ':');

        if ($separatorPosition === false) {
            throw new InvalidArgumentException(
                'Each recovery-key lookup key must use the format key-id:base64:value.',
            );
        }

        $keyId = substr($entry, 0, $separatorPosition);
        $encodedKey = substr($entry, $separatorPosition + 1);

        if (preg_match('/^[A-Za-z0-9_-]{1,32}$/', $keyId) !== 1 || ! str_starts_with($encodedKey, 'base64:')) {
            throw new InvalidArgumentException(
                'Each recovery-key lookup key must use the format key-id:base64:value.',
            );
        }

        return [$keyId, substr($encodedKey, strlen('base64:'))];
    }

    /**
     * Decode one key strictly and reject values too weak or unusually large for HMAC-SHA-256.
     */
    private function decodeKey(string $keyId, string $encodedKey): string
    {
        $decodedKey = base64_decode($encodedKey, true);
        $length = is_string($decodedKey) ? strlen($decodedKey) : 0;

        if ($length < self::MINIMUM_KEY_BYTES || $length > self::MAXIMUM_KEY_BYTES) {
            throw new InvalidArgumentException(
                "Recovery-key lookup key [{$keyId}] must decode to between 32 and 64 bytes.",
            );
        }

        return $decodedKey;
    }
}
