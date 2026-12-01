<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\GeneratedRecoveryKeyData;
use App\Application\Account\Notifications\PublicRecoveryKeyChangeRequestedNotification;
use App\Application\Auth\PublicAuthConfiguration;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestPublicUserRecoveryKeyChange
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
        private RecoveryKeyGenerator $keyGenerator,
        private RecoveryKeyLookupDigester $lookupDigester,
        private Hasher $hasher,
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Start delayed recovery-key rotation without replacing the currently active recovery key.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function request(User $user): GeneratedRecoveryKeyData
    {
        $this->assertChangeCanBeRequested($user);

        $rawRecoveryKey = $this->keyGenerator->generate();
        $lookup = $this->lookupDigester->current($rawRecoveryKey);
        $reportToken = Str::random(64);
        $requestedAt = now();
        $activatesAt = $requestedAt->copy()->addSeconds($this->authConfig->recoveryKeyChangeActivationDelaySeconds());

        /** @var UserRecoveryKeyChangeRequest $changeRequest */
        $changeRequest = $this->database->connection('app')->transaction(function () use (
            $user,
            $rawRecoveryKey,
            $lookup,
            $reportToken,
            $requestedAt,
            $activatesAt,
        ): UserRecoveryKeyChangeRequest {
            return UserRecoveryKeyChangeRequest::query()->create([
                'user_id' => $user->getKey(),
                'new_recovery_key_hash' => $this->hasher->make($rawRecoveryKey),
                'new_recovery_key_lookup_key_id' => $lookup->keyId,
                'new_recovery_key_lookup_digest' => $lookup->digest,
                'status' => RecoveryKeyChangeStatus::Pending,
                'report_token_hash' => hash('sha256', $reportToken),
                'report_token_encrypted' => Crypt::encryptString($reportToken),
                'requested_at' => $requestedAt,
                'activates_at' => $activatesAt,
            ]);
        });

        $user->notify(new PublicRecoveryKeyChangeRequestedNotification($changeRequest, $reportToken));
        $this->accountLogger->recoveryKeyChangeRequested($user, $changeRequest);

        return new GeneratedRecoveryKeyData(
            user: $user->refresh(),
            recoveryKey: $rawRecoveryKey,
            generatedAt: $requestedAt,
            activatesAt: $activatesAt,
            changeRequest: $changeRequest,
        );
    }

    /**
     * Enforce configured delayed-rotation rules before creating a pending request.
     *
     * @throws ValidationException
     */
    private function assertChangeCanBeRequested(User $user): void
    {
        if ($user->getRawOriginal('recovery_key_hash') === null) {
            throw ValidationException::withMessages([
                'recoveryKey' => __('Generate your first recovery key before requesting a change.'),
            ]);
        }

        $changeMode = $this->authConfig->recoveryKeyChangeMode();

        if ($changeMode === 'disabled') {
            throw ValidationException::withMessages([
                'recoveryKey' => __('Recovery key changes are currently disabled.'),
            ]);
        }

        if ($changeMode === 'shop') {
            throw ValidationException::withMessages([
                'recoveryKey' => __('Recovery key changes will be available through the item shop.'),
            ]);
        }

        $availableAt = $this->availableAt($user);

        if ($availableAt !== null && $availableAt->isFuture()) {
            throw ValidationException::withMessages([
                'recoveryKey' => __('You can request a recovery key change after :date.', ['date' => $availableAt->format('Y-m-d H:i:s T')]),
            ]);
        }

        $hasPendingChange = $user->recoveryKeyChangeRequests()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->exists();

        if ($hasPendingChange) {
            throw ValidationException::withMessages([
                'recoveryKey' => __('A recovery key change is already pending.'),
            ]);
        }
    }

    /**
     * Resolve when the active recovery key becomes eligible for delayed rotation.
     */
    private function availableAt(User $user): ?Carbon
    {
        $generatedAt = $user->getAttribute('recovery_key_generated_at');

        if (! $generatedAt instanceof Carbon) {
            return null;
        }

        return $generatedAt->copy()->addSeconds(
            $this->authConfig->recoveryKeyChangeAfterGenerationCooldownSeconds(),
        );
    }
}
