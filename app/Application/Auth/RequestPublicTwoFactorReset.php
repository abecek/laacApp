<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Account\RecoveryKeyCredentialVerifier;
use App\Application\Auth\Notifications\PublicTwoFactorResetRequestedNotification;
use App\Domain\Auth\PublicTwoFactorResetStatus;
use App\Models\Auth\UserTwoFactorResetRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.CyclomaticComplexity")
 * @SuppressWarnings("PHPMD.NPathComplexity")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestPublicTwoFactorReset
{
    public function __construct(
        private RecoveryKeyCredentialVerifier $credentialVerifier,
        private PublicAuthRateLimiter $rateLimiter,
        private PublicTwoFactorConfiguration $configuration,
        private PublicAuthConfiguration $authConfiguration,
        private DatabaseManager $database,
        private AccountActivityLogger $logger,
    ) {}

    /**
     * @throws Throwable
     */
    public function request(
        #[SensitiveParameter] string $recoveryKey,
        ?string $ipAddress,
    ): UserTwoFactorResetRequest {
        if (! $this->configuration->enabled()) {
            throw ValidationException::withMessages([
                'recoveryKey' => __('Two-factor authentication is currently disabled.'),
            ]);
        }

        $normalizedKey = $this->credentialVerifier->normalize($recoveryKey);
        $this->rateLimiter->hitTwoFactorReset($ipAddress, $normalizedKey);

        if (! $this->credentialVerifier->isValidFormat($normalizedKey)) {
            throw $this->invalidCredential();
        }

        try {
            $user = $this->credentialVerifier->resolveActiveUser($normalizedKey);
        } catch (ValidationException) {
            throw $this->invalidCredential();
        }
        $token = bin2hex(random_bytes(32));

        /** @var array{request: UserTwoFactorResetRequest, previous_last_used_at: mixed} $result */
        $result = $this->database->connection('app')->transaction(function () use (
            $user,
            $normalizedKey,
            $token,
        ): array {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            try {
                $this->credentialVerifier->verifyLockedUser($lockedUser, $normalizedKey);
            } catch (ValidationException) {
                throw $this->invalidCredential();
            }

            $lastUsedAt = $lockedUser->getAttribute('recovery_key_last_used_at');
            $cooldownDays = $this->authConfiguration->recoveryKeyUsageCooldownDays();

            if ($cooldownDays > 0 && $lastUsedAt instanceof Carbon) {
                $availableAt = $lastUsedAt->copy()->addDays($cooldownDays);

                if ($availableAt->isFuture()) {
                    throw ValidationException::withMessages([
                        'recoveryKey' => __('This recovery key was used recently. Try again after :time.', [
                            'time' => $availableAt->format('Y-m-d H:i:s T'),
                        ]),
                    ]);
                }
            }

            if (! $lockedUser->hasPublicTwoFactorAuthentication()) {
                throw $this->invalidCredential();
            }

            if ($lockedUser->twoFactorResetRequests()
                ->where('status', PublicTwoFactorResetStatus::Pending)
                ->exists()
            ) {
                throw ValidationException::withMessages([
                    'recoveryKey' => __('A two-factor reset is already pending for this account.'),
                ]);
            }

            $now = now();
            $previousLastUsedAt = $lockedUser->getRawOriginal('recovery_key_last_used_at');
            $lockedUser->forceFill(['recovery_key_last_used_at' => $now])->save();

            return [
                'request' => UserTwoFactorResetRequest::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'status' => PublicTwoFactorResetStatus::Pending,
                    'security_token_hash' => hash('sha256', $token),
                    'requested_at' => $now,
                    'activates_at' => $now->copy()->addMinutes($this->configuration->resetDelayMinutes()),
                ]),
                'previous_last_used_at' => $previousLastUsedAt,
            ];
        });
        $resetRequest = $result['request'];

        try {
            $user->notify(new PublicTwoFactorResetRequestedNotification($resetRequest, $token));
        } catch (Throwable $exception) {
            $this->cancelAfterNotificationFailure($resetRequest, $result['previous_last_used_at']);
            $this->logger->publicTwoFactorNotificationFailed($user, 'reset_requested', $exception);

            throw $exception;
        }

        $this->logger->publicTwoFactorResetRequested($user, (int) $resetRequest->getKey());

        return $resetRequest;
    }

    private function cancelAfterNotificationFailure(
        UserTwoFactorResetRequest $resetRequest,
        mixed $previousLastUsedAt,
    ): void {
        $this->database->connection('app')->transaction(function () use ($resetRequest, $previousLastUsedAt): void {
            /** @var UserTwoFactorResetRequest|null $lockedRequest */
            $lockedRequest = UserTwoFactorResetRequest::query()
                ->whereKey($resetRequest->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest instanceof UserTwoFactorResetRequest
                || $lockedRequest->getRawOriginal('status') !== PublicTwoFactorResetStatus::Pending->value
            ) {
                return;
            }

            /** @var User|null $lockedUser */
            $lockedUser = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->first();

            $lockedRequest->forceFill([
                'status' => PublicTwoFactorResetStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            if ($lockedUser instanceof User) {
                $lockedUser->forceFill(['recovery_key_last_used_at' => $previousLastUsedAt])->save();
            }
        });
    }

    private function invalidCredential(): ValidationException
    {
        return ValidationException::withMessages([
            'recoveryKey' => __('We could not request a two-factor reset with the provided account details.'),
        ]);
    }
}
