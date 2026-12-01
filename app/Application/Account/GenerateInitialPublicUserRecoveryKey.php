<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\GeneratedRecoveryKeyData;
use App\Application\Account\Notifications\PublicRecoveryKeyGeneratedNotification;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class GenerateInitialPublicUserRecoveryKey
{
    public function __construct(
        private RecoveryKeyGenerator $keyGenerator,
        private RecoveryKeyLookupDigester $lookupDigester,
        private Hasher $hasher,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Generate the first public recovery key and show the raw value only to the current response.
     *
     * @throws ValidationException
     */
    public function generate(User $user): GeneratedRecoveryKeyData
    {
        if ($user->getRawOriginal('recovery_key_hash') !== null) {
            throw ValidationException::withMessages([
                'recoveryKey' => __('This account already has an active recovery key.'),
            ]);
        }

        $rawRecoveryKey = $this->keyGenerator->generate();
        $lookup = $this->lookupDigester->current($rawRecoveryKey);
        $generatedAt = now();

        $user->forceFill([
            'recovery_key_hash' => $this->hasher->make($rawRecoveryKey),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => $generatedAt,
            'recovery_key_last_used_at' => null,
            'recovery_key_revoked_at' => null,
        ])->save();

        $user->notify(new PublicRecoveryKeyGeneratedNotification($generatedAt));
        $this->accountLogger->recoveryKeyGenerated($user, $generatedAt);

        return new GeneratedRecoveryKeyData(
            user: $user->refresh(),
            recoveryKey: $rawRecoveryKey,
            generatedAt: $generatedAt,
        );
    }
}
