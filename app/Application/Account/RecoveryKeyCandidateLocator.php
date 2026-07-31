<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\RecoveryKeyLookupCandidateData;
use App\Application\Account\Data\RecoveryKeyLookupDigestData;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Locate one recovery-key owner with two bounded indexed queries and no bcrypt work.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RecoveryKeyCandidateLocator
{
    public function __construct(
        private RecoveryKeyLookupDigester $digester,
        private RecoveryKeyLookupOperationsLogger $operationsLogger,
    ) {}

    /**
     * Return exactly one active or pending candidate while rejecting inconsistent duplicate material.
     *
     * @throws ValidationException
     */
    public function locate(string $normalizedKey): RecoveryKeyLookupCandidateData
    {
        $digests = $this->digester->candidates($normalizedKey);
        $users = $this->activeUsers($digests);
        $pendingChanges = $this->pendingChanges($digests);
        $candidateCount = $users->count() + $pendingChanges->count();

        if ($candidateCount === 0) {
            throw $this->invalidRecoveryKeyException();
        }

        if ($candidateCount !== 1) {
            $this->operationsLogger->ambiguousCandidates($users->count(), $pendingChanges->count());

            throw $this->invalidRecoveryKeyException();
        }

        return new RecoveryKeyLookupCandidateData(
            user: $users->first(),
            pendingChange: $pendingChanges->first(),
        );
    }

    /**
     * Confirm that a locked record still contains lookup material derived from the submitted raw key.
     */
    public function matchesStoredLookup(
        string $normalizedKey,
        mixed $storedKeyId,
        mixed $storedDigest,
    ): bool {
        if (! is_string($storedKeyId) || ! is_string($storedDigest)) {
            return false;
        }

        foreach ($this->digester->candidates($normalizedKey) as $candidate) {
            if ($candidate->keyId === $storedKeyId && hash_equals($candidate->digest, $storedDigest)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Query active identities by indexed key-ID/digest pairs and retain a second row to detect corruption.
     *
     * @param  list<RecoveryKeyLookupDigestData>  $digests
     * @return Collection<int, User>
     */
    private function activeUsers(array $digests): Collection
    {
        return User::query()
            ->where('status', PublicUserStatus::Active->value)
            ->whereNotNull('recovery_key_hash')
            ->whereNull('recovery_key_revoked_at')
            ->where(fn (Builder $query): Builder => $this->applyDigestPairs(
                $query,
                $digests,
                'recovery_key_lookup_key_id',
                'recovery_key_lookup_digest',
            ))
            ->limit(2)
            ->get();
    }

    /**
     * Query pending rotations separately so callers can preserve the existing not-active-yet response.
     *
     * @param  list<RecoveryKeyLookupDigestData>  $digests
     * @return Collection<int, UserRecoveryKeyChangeRequest>
     */
    private function pendingChanges(array $digests): Collection
    {
        return UserRecoveryKeyChangeRequest::query()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->where(fn (Builder $query): Builder => $this->applyDigestPairs(
                $query,
                $digests,
                'new_recovery_key_lookup_key_id',
                'new_recovery_key_lookup_digest',
            ))
            ->limit(2)
            ->get();
    }

    /**
     * Keep each key identifier coupled to its digest so rotation queries use the composite indexes.
     *
     * @param  list<RecoveryKeyLookupDigestData>  $digests
     */
    private function applyDigestPairs(
        Builder $query,
        array $digests,
        string $keyIdColumn,
        string $digestColumn,
    ): Builder {
        foreach ($digests as $index => $digest) {
            $method = $index === 0 ? 'where' : 'orWhere';
            $query->{$method}(static fn (Builder $pair): Builder => $pair
                ->where($keyIdColumn, $digest->keyId)
                ->where($digestColumn, $digest->digest));
        }

        return $query;
    }

    private function invalidRecoveryKeyException(): ValidationException
    {
        return ValidationException::withMessages([
            'recoveryKey' => 'We could not change the email address with the provided account details.',
        ]);
    }
}
