<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Own recovery-key normalization, bounded candidate resolution, final bcrypt verification, and pepper upgrades.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RecoveryKeyCredentialVerifier
{
    public function __construct(
        private Hasher $hasher,
        private RecoveryKeyFormat $format,
        private RecoveryKeyCandidateLocator $candidateLocator,
        private RecoveryKeyLookupDigester $digester,
        private RecoveryKeyLookupOperationsLogger $operationsLogger,
        private CharacterAccessHolds $holds,
    ) {}

    public function normalize(string $recoveryKey): string
    {
        return $this->format->normalize($recoveryKey);
    }

    public function isValidFormat(string $recoveryKey): bool
    {
        return $this->format->isValid($recoveryKey);
    }

    /**
     * Resolve an active user or verify and reject a pending key with its existing user-facing status.
     */
    public function resolveActiveUser(string $normalizedKey): User
    {
        $candidate = $this->candidateLocator->locate($normalizedKey);

        if ($candidate->pendingChange !== null) {
            $this->rejectPendingRecoveryKey($candidate->pendingChange, $normalizedKey);
        }

        if (! $candidate->user instanceof User) {
            throw $this->invalidRecoveryKeyException();
        }

        return $candidate->user;
    }

    /**
     * Recheck a locked active user once and upgrade only the deterministic lookup material when needed.
     */
    public function verifyLockedUser(User $user, string $normalizedKey): void
    {
        if (
            $user->getRawOriginal('status') !== PublicUserStatus::Active->value
            || $user->getAttribute('recovery_key_revoked_at') !== null
            || $this->holds->getWebRestriction($user) === 'security_report'
        ) {
            throw $this->invalidRecoveryKeyException();
        }

        $userId = (int) $user->getKey();

        if (! $this->candidateLocator->matchesStoredLookup(
            $normalizedKey,
            $user->getRawOriginal('recovery_key_lookup_key_id'),
            $user->getRawOriginal('recovery_key_lookup_digest'),
        )) {
            $this->operationsLogger->storedLookupMismatch('user', $userId);

            throw $this->invalidRecoveryKeyException();
        }

        if (! $this->hasher->check($normalizedKey, (string) $user->getRawOriginal('recovery_key_hash'))) {
            $this->operationsLogger->bcryptMismatch('user', $userId);

            throw $this->invalidRecoveryKeyException();
        }

        $this->upgradeLookupDigest($user, $normalizedKey);
    }

    /**
     * Verify one indexed pending candidate before exposing its not-active-yet state.
     */
    private function rejectPendingRecoveryKey(
        UserRecoveryKeyChangeRequest $changeRequest,
        string $normalizedKey,
    ): never {
        $changeRequestId = (int) $changeRequest->getKey();

        if (! $this->candidateLocator->matchesStoredLookup(
            $normalizedKey,
            $changeRequest->getRawOriginal('new_recovery_key_lookup_key_id'),
            $changeRequest->getRawOriginal('new_recovery_key_lookup_digest'),
        )) {
            $this->operationsLogger->storedLookupMismatch('pending_change', $changeRequestId);

            throw $this->invalidRecoveryKeyException();
        }

        if (! $this->hasher->check(
            $normalizedKey,
            (string) $changeRequest->getRawOriginal('new_recovery_key_hash'),
        )) {
            $this->operationsLogger->bcryptMismatch('pending_change', $changeRequestId);

            throw $this->invalidRecoveryKeyException();
        }

        throw ValidationException::withMessages([
            'recoveryKey' => 'This recovery key is not active yet. It will become active at '
                .$this->dateTimeString($changeRequest, 'activates_at').'.',
        ]);
    }

    /**
     * Move a successfully verified record to the current deployment key without changing the raw recovery key.
     */
    private function upgradeLookupDigest(User $user, string $normalizedKey): void
    {
        $current = $this->digester->current($normalizedKey);

        if (
            $user->getRawOriginal('recovery_key_lookup_key_id') === $current->keyId
            && $user->getRawOriginal('recovery_key_lookup_digest') === $current->digest
        ) {
            return;
        }

        $user->forceFill([
            'recovery_key_lookup_key_id' => $current->keyId,
            'recovery_key_lookup_digest' => $current->digest,
        ])->save();
    }

    private function invalidRecoveryKeyException(): ValidationException
    {
        return ValidationException::withMessages([
            'recoveryKey' => 'We could not change the email address with the provided account details.',
        ]);
    }

    private function dateTimeString(UserRecoveryKeyChangeRequest $changeRequest, string $attribute): string
    {
        $value = $changeRequest->getAttribute($attribute);

        return $value instanceof Carbon ? $value->format('Y-m-d H:i:s T') : 'unknown time';
    }
}
