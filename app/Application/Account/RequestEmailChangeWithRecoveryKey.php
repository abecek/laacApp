<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Auth\Data\CreatedEmailChangeRequestData;
use App\Application\Auth\Notifications\PublicEmailChangeConfirmationNotification;
use App\Application\Auth\Notifications\PublicEmailChangeSecurityNotification;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class RequestEmailChangeWithRecoveryKey
{
    public function __construct(
        private Hasher $hasher,
        private DatabaseManager $database,
        private PublicAuthRateLimiter $rateLimiter,
        private PublicAuthConfiguration $authConfig,
        private Encrypter $encrypter,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Keep the current identity active while a recovery key authorizes new-mailbox confirmation.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function request(
        string $recoveryKey,
        string $newEmail,
        ?string $ipAddress,
        ?string $userAgent,
    ): CreatedEmailChangeRequestData {
        $normalizedKey = $this->normalizeRecoveryKey($recoveryKey);
        $normalizedNewEmail = strtolower(trim($newEmail));

        $this->rateLimiter->hitRecoveryKeyEmailChange($ipAddress, $normalizedKey);
        $this->validateInput($normalizedKey, $normalizedNewEmail);

        $user = $this->findEligibleUserByRecoveryKey($normalizedKey);
        $confirmationToken = bin2hex(random_bytes(32));
        $securityToken = bin2hex(random_bytes(32));
        /** @var Carbon $supersededAt */
        $supersededAt = now();
        /** @var list<int> $supersededRequestIds */
        $supersededRequestIds = [];
        /** @var Carbon $expiresAt */
        $expiresAt = now()->addMinutes($this->authConfig->emailChangeTokenTtlMinutes());

        /** @var UserEmailChangeRequest $changeRequest */
        $changeRequest = $this->database->connection('app')->transaction(
            function () use (
                $user,
                $normalizedKey,
                $normalizedNewEmail,
                $confirmationToken,
                $securityToken,
                $expiresAt,
                $supersededAt,
                &$supersededRequestIds,
                $ipAddress,
                $userAgent,
            ): UserEmailChangeRequest {
                /** @var User $lockedUser */
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $this->ensureLockedUserCanUseRecoveryKey($lockedUser, $normalizedKey);
                $this->validateNewEmail($lockedUser, $normalizedNewEmail);

                /** @var list<int> $supersededRequestIds */
                $supersededRequestIds = UserEmailChangeRequest::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('status', EmailChangeRequestStatus::Pending)
                    ->pluck('id')
                    ->map(static fn (mixed $requestId): int => (int) $requestId)
                    ->all();

                UserEmailChangeRequest::query()
                    ->whereKey($supersededRequestIds)
                    ->update([
                        'status' => EmailChangeRequestStatus::Cancelled,
                        'cancelled_at' => $supersededAt,
                    ]);

                return UserEmailChangeRequest::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'method' => EmailChangeMethod::RecoveryKey,
                    'old_email' => strtolower((string) $lockedUser->email),
                    'new_email' => $normalizedNewEmail,
                    'confirmation_token_hash' => $this->hashToken($confirmationToken),
                    'security_token_hash' => $this->hashToken($securityToken),
                    'security_token_ciphertext' => $this->encrypter->encryptString($securityToken),
                    'status' => EmailChangeRequestStatus::Pending,
                    'requested_at' => now(),
                    'expires_at' => $expiresAt,
                    'confirmed_at' => null,
                    'cancelled_at' => null,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent,
                    'support_ticket_id' => null,
                    'reported_at' => null,
                ]);
            },
        );

        try {
            $this->notifyMailboxes($user, $changeRequest, $confirmationToken, $securityToken, $expiresAt);
        } catch (Throwable $exception) {
            $this->cancelAfterDeliveryFailure(
                $changeRequest,
                $supersededRequestIds,
                $supersededAt,
            );
            $this->accountLogger->emailChangeNotificationFailed($user, $changeRequest, $exception);

            throw $exception;
        }

        $this->accountLogger->emailChangeRequested($user, $changeRequest);

        return new CreatedEmailChangeRequestData(
            request: $changeRequest,
            confirmationToken: $confirmationToken,
            securityToken: $securityToken,
            expiresAt: $expiresAt,
        );
    }

    /**
     * Deliver independent confirmation and security links without exposing token material to callers.
     */
    private function notifyMailboxes(
        User $user,
        UserEmailChangeRequest $changeRequest,
        string $confirmationToken,
        string $securityToken,
        Carbon $expiresAt,
    ): void {
        Notification::route('mail', $changeRequest->new_email)->notify(
            new PublicEmailChangeConfirmationNotification($changeRequest, $confirmationToken, $expiresAt),
        );
        Notification::route('mail', (string) $user->email)->notify(
            new PublicEmailChangeSecurityNotification($user, $changeRequest, $securityToken, $expiresAt),
        );
    }

    private function validateInput(string $recoveryKey, string $newEmail): void
    {
        $errors = [];

        if (! preg_match('/^[A-Z2-9]{4}(?:-[A-Z2-9]{4}){5}$/', $recoveryKey)) {
            $errors['recoveryKey'] = 'Enter a valid recovery key.';
        }

        if (! filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 255) {
            $errors['newEmail'] = 'Enter a valid new email address.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function findEligibleUserByRecoveryKey(string $recoveryKey): User
    {
        /** @var iterable<User> $users */
        $users = User::query()
            ->where('status', PublicUserStatus::Active->value)
            ->whereNotNull('recovery_key_hash')
            ->whereNull('recovery_key_revoked_at')
            ->cursor();

        foreach ($users as $user) {
            if ($this->hasher->check($recoveryKey, (string) $user->getRawOriginal('recovery_key_hash'))) {
                return $user;
            }
        }

        $this->rejectPendingRecoveryKey($recoveryKey);

        throw $this->invalidRecoveryKeyException();
    }

    private function rejectPendingRecoveryKey(string $recoveryKey): void
    {
        /** @var iterable<UserRecoveryKeyChangeRequest> $changeRequests */
        $changeRequests = UserRecoveryKeyChangeRequest::query()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->cursor();

        foreach ($changeRequests as $changeRequest) {
            if (
                ! $this->hasher->check(
                    $recoveryKey,
                    (string) $changeRequest->getRawOriginal('new_recovery_key_hash')
                )
            ) {
                continue;
            }

            throw ValidationException::withMessages([
                'recoveryKey' => 'This recovery key is not active yet. It will become active at '
                    .$this->dateTimeString($changeRequest, 'activates_at').'.',
            ]);
        }
    }

    private function ensureRecoveryKeyCanBeUsed(User $user): void
    {
        $cooldownDays = $this->authConfig->recoveryKeyUsageCooldownDays();

        if ($cooldownDays <= 0) {
            return;
        }

        $lastUsedAt = $user->getAttribute('recovery_key_last_used_at');

        if (! $lastUsedAt instanceof Carbon) {
            return;
        }

        $availableAt = $lastUsedAt->copy()->addDays($cooldownDays);

        if (now()->lessThan($availableAt)) {
            throw ValidationException::withMessages([
                'recoveryKey' => 'This recovery key was used recently. You can use it again after '
                    .$availableAt->format('Y-m-d H:i:s T').'.',
            ]);
        }
    }

    private function ensureLockedUserCanUseRecoveryKey(User $user, string $recoveryKey): void
    {
        if (
            $user->getRawOriginal('status') !== PublicUserStatus::Active->value
            || $user->getAttribute('recovery_key_revoked_at') !== null
            || ! $this->hasher->check($recoveryKey, (string) $user->getRawOriginal('recovery_key_hash'))
        ) {
            throw $this->invalidRecoveryKeyException();
        }

        $this->ensureRecoveryKeyCanBeUsed($user);
    }

    private function validateNewEmail(User $user, string $newEmail): void
    {
        if (strcasecmp((string) $user->email, $newEmail) === 0) {
            throw ValidationException::withMessages([
                'newEmail' => 'The new email address must be different from the current account email.',
            ]);
        }

        if (User::query()->where('email', $newEmail)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'newEmail' => 'This email address is already used by another account.',
            ]);
        }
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

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Invalidate undelivered links and restore requests superseded only by this failed attempt.
     *
     * @param  list<int>  $supersededRequestIds
     */
    private function cancelAfterDeliveryFailure(
        UserEmailChangeRequest $changeRequest,
        array $supersededRequestIds,
        Carbon $supersededAt,
    ): void {
        $this->database->connection('app')->transaction(
            function () use ($changeRequest, $supersededRequestIds, $supersededAt): void {
                UserEmailChangeRequest::query()
                    ->whereKey($changeRequest->getKey())
                    ->where('status', EmailChangeRequestStatus::Pending)
                    ->update([
                        'status' => EmailChangeRequestStatus::Cancelled,
                        'cancelled_at' => now(),
                    ]);

                UserEmailChangeRequest::query()
                    ->whereKey($supersededRequestIds)
                    ->where('status', EmailChangeRequestStatus::Cancelled)
                    ->where('cancelled_at', $supersededAt)
                    ->where('expires_at', '>', now())
                    ->update([
                        'status' => EmailChangeRequestStatus::Pending,
                        'cancelled_at' => null,
                    ]);
            },
        );

        $changeRequest->refresh();
    }

    private function normalizeRecoveryKey(string $recoveryKey): string
    {
        return strtoupper(trim($recoveryKey));
    }
}
