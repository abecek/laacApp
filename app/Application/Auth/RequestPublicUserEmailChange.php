<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Data\CreatedEmailChangeRequestData;
use App\Application\Auth\Exceptions\CurrentPasswordInvalidException;
use App\Application\Auth\Notifications\PublicEmailChangeConfirmationNotification;
use App\Application\Auth\Notifications\PublicEmailChangeSecurityNotification;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Models\Auth\UserEmailChangeRequest;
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
final readonly class RequestPublicUserEmailChange
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
        private Hasher $hasher,
        private Encrypter $encrypter,
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Keep the current email active while issuing one-time links to both mailboxes.
     *
     * @throws CurrentPasswordInvalidException
     * @throws Throwable
     * @throws ValidationException
     */
    public function request(
        User $user,
        string $currentPassword,
        string $newEmail,
        ?string $ipAddress,
        ?string $userAgent,
    ): CreatedEmailChangeRequestData {
        $this->ensureEnabled();
        $this->ensureCurrentPassword($user, $currentPassword);

        $normalizedEmail = strtolower(trim($newEmail));
        $this->validateNewEmail($user, $normalizedEmail);
        $this->ensureCooldownElapsed($user);

        $confirmationToken = bin2hex(random_bytes(32));
        $securityToken = bin2hex(random_bytes(32));
        /** @var Carbon $expiresAt */
        $expiresAt = now()->addMinutes($this->authConfig->emailChangeTokenTtlMinutes());

        /** @var UserEmailChangeRequest $changeRequest */
        $changeRequest = $this->database->connection('app')->transaction(
            function () use (
                $user,
                $currentPassword,
                $normalizedEmail,
                $confirmationToken,
                $securityToken,
                $expiresAt,
                $ipAddress,
                $userAgent,
            ): UserEmailChangeRequest {
                /** @var User $lockedUser */
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $this->ensureCurrentPassword($lockedUser, $currentPassword);
                $this->validateNewEmail($lockedUser, $normalizedEmail);
                $this->ensureCooldownElapsed($lockedUser);
                $this->expireStaleRequests($lockedUser);
                $this->ensureNoPendingRequest($lockedUser);

                return UserEmailChangeRequest::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'method' => EmailChangeMethod::AccountAction,
                    'old_email' => strtolower((string) $lockedUser->email),
                    'new_email' => $normalizedEmail,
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
            Notification::route('mail', $normalizedEmail)->notify(
                new PublicEmailChangeConfirmationNotification($changeRequest, $confirmationToken, $expiresAt),
            );
            Notification::route('mail', (string) $user->email)->notify(
                new PublicEmailChangeSecurityNotification($user, $changeRequest, $securityToken, $expiresAt),
            );
        } catch (Throwable $exception) {
            $this->cancelAfterDeliveryFailure($changeRequest);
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

    private function ensureEnabled(): void
    {
        if (! $this->authConfig->emailChangeEnabled()) {
            throw ValidationException::withMessages([
                'newEmail' => __('Email changes are disabled by application configuration.'),
            ]);
        }
    }

    /**
     * Reject a stale or hostile session before any request record or notification is created.
     */
    private function ensureCurrentPassword(User $user, string $currentPassword): void
    {
        if (! $this->hasher->check($currentPassword, (string) $user->password)) {
            throw new CurrentPasswordInvalidException;
        }
    }

    private function validateNewEmail(User $user, string $newEmail): void
    {
        if (! filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 255) {
            throw ValidationException::withMessages(['newEmail' => __('Enter a valid new email address.')]);
        }

        if (strcasecmp((string) $user->email, $newEmail) === 0) {
            throw ValidationException::withMessages([
                'newEmail' => __('The new email address must be different from the current account email.'),
            ]);
        }

        if (User::query()->where('email', $newEmail)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'newEmail' => __('This email address is already used by another account.'),
            ]);
        }
    }

    private function ensureCooldownElapsed(User $user): void
    {
        $cooldownDays = $this->authConfig->emailChangeCooldownDays();

        if ($cooldownDays <= 0) {
            return;
        }

        /** @var UserEmailChangeRequest|null $lastChange */
        $lastChange = UserEmailChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->where('method', EmailChangeMethod::AccountAction)
            ->where('status', EmailChangeRequestStatus::Confirmed)
            ->latest('confirmed_at')
            ->first();
        $confirmedAt = $lastChange?->confirmed_at;

        if (! $confirmedAt instanceof Carbon) {
            return;
        }

        $availableAt = $confirmedAt->copy()->addDays($cooldownDays);

        if (now()->lessThan($availableAt)) {
            throw ValidationException::withMessages([
                'newEmail' => __('You can request another email change after :date.', [
                    'date' => $availableAt->format('Y-m-d H:i:s T'),
                ]),
            ]);
        }
    }

    private function expireStaleRequests(User $user): void
    {
        UserEmailChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmailChangeRequestStatus::Pending)
            ->where('expires_at', '<=', now())
            ->update(['status' => EmailChangeRequestStatus::Expired]);
    }

    private function ensureNoPendingRequest(User $user): void
    {
        if (UserEmailChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmailChangeRequestStatus::Pending)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'newEmail' => __('An email change request is already waiting for confirmation.'),
            ]);
        }
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function cancelAfterDeliveryFailure(UserEmailChangeRequest $changeRequest): void
    {
        UserEmailChangeRequest::query()
            ->whereKey($changeRequest->getKey())
            ->where('status', EmailChangeRequestStatus::Pending)
            ->update([
                'status' => EmailChangeRequestStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

        $changeRequest->refresh();
    }
}
