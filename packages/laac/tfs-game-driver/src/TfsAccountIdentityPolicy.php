<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Domain\GameAccount\GameAccountFailureCategory;

/**
 * Decide what the supported TFS schemas accept as an account identity and credential.
 *
 * These rules are a property of the engine schema rather than of any single operation, so they live
 * beside the driver instead of inside it. Keeping them here also keeps the driver focused on
 * orchestrating connections and queries.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class TfsAccountIdentityPolicy
{
    public const string HASH_ALGORITHM = 'sha1';

    /** Reject an identity the account table cannot store before a transaction is opened. */
    public function validateIdentity(string $nickname, string $email): void
    {
        if ($nickname === '' || mb_strlen($nickname) > 32) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The account name does not satisfy the TFS schema constraints.',
            );
        }

        $this->validateEmail($email);
    }

    public function validateEmail(string $email): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The email address does not satisfy the TFS schema constraints.',
            );
        }
    }

    public function usesSupportedHashAlgorithm(): bool
    {
        return config('tfs-game-driver.password_hash') === self::HASH_ALGORITHM;
    }

    /**
     * Produce the engine-compatible credential.
     *
     * SHA-1 is a compatibility requirement of the supported TFS login servers, not a recommendation:
     * LAAC hashes the portal password independently with the configured application hasher.
     */
    public function hashPassword(string $plainPassword): string
    {
        if (! $this->usesSupportedHashAlgorithm()) {
            throw new GameAccountOperationException(
                GameAccountFailureCategory::ConfigurationInvalid,
                'The configured TFS password hashing strategy is not supported.',
            );
        }

        return sha1($plainPassword);
    }

    /** Build a 40-character value outside TFS's lowercase hexadecimal SHA-1 output space. */
    public function pendingEmailVerificationPassword(string $idempotencyKey): string
    {
        return '!'.substr(hash('sha256', $idempotencyKey), 0, 39);
    }
}
