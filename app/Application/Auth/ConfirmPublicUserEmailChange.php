<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\EmailChangeTokenExpiredException;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\Auth\Notifications\PublicEmailChangedNewNotification;
use App\Application\Auth\Notifications\PublicEmailChangedOldNotification;
use App\Application\GameAccount\SynchronizeLinkedGameAccountCredentials;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ConfirmPublicUserEmailChange
{
    public function __construct(
        private DatabaseManager $database,
        private Encrypter $encrypter,
        private AccountActivityLogger $accountLogger,
        private SynchronizeLinkedGameAccountCredentials $gameCredentials,
    ) {}

    /**
     * Check a one-time confirmation link without mutating its request from GET.
     *
     * @throws EmailChangeTokenExpiredException
     * @throws EmailChangeTokenInvalidException
     */
    public function ensureCanConfirm(UserEmailChangeRequest $changeRequest, string $rawToken): void
    {
        $this->ensureTokenMatches($changeRequest, $rawToken);
        $this->ensurePending($changeRequest);

        if (now()->greaterThanOrEqualTo($changeRequest->expires_at)) {
            throw new EmailChangeTokenExpiredException;
        }
    }

    /**
     * Record an unexpected controller-level confirmation failure without exposing token material.
     */
    public function recordFailure(UserEmailChangeRequest $changeRequest, Throwable $exception): void
    {
        $this->accountLogger->emailChangeConfirmationFailed($changeRequest, $exception);
    }

    /**
     * Atomically move the verified identity to the new mailbox and consume the request.
     *
     * @throws EmailChangeTokenExpiredException
     * @throws EmailChangeTokenInvalidException
     * @throws Throwable
     * @throws ValidationException
     */
    public function confirm(UserEmailChangeRequest $changeRequest, string $rawToken): User
    {
        $this->ensureCanConfirm($changeRequest, $rawToken);

        /** @var User $user */
        $user = $this->database->connection('app')->transaction(
            function () use ($changeRequest, $rawToken): User {
                /** @var UserEmailChangeRequest $lockedRequest */
                $lockedRequest = UserEmailChangeRequest::query()
                    ->whereKey($changeRequest->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->ensureCanConfirm($lockedRequest, $rawToken);

                /** @var User $lockedUser */
                $lockedUser = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();
                $this->ensureCurrentEmailMatches($lockedUser, $lockedRequest);
                $this->ensureNewEmailAvailable($lockedUser, $lockedRequest);
                $gameOperation = $this->gameCredentials->updateEmail(
                    $lockedUser,
                    strtolower($lockedRequest->new_email),
                );

                $lockedUser->forceFill([
                    'email' => strtolower($lockedRequest->new_email),
                    'email_verified_at' => now(),
                    'remember_token' => Str::random(60),
                    'auth_session_version' => ((int) $lockedUser->auth_session_version) + 1,
                    'recovery_key_last_used_at' => $lockedRequest->method === EmailChangeMethod::RecoveryKey
                        ? now()
                        : $lockedUser->getAttribute('recovery_key_last_used_at'),
                ])->save();

                $lockedRequest->forceFill([
                    'status' => EmailChangeRequestStatus::Confirmed,
                    'confirmed_at' => now(),
                ])->save();

                UserEmailVerificationToken::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                UserPasswordResetToken::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                UserPasswordChangeToken::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                $this->gameCredentials->complete($gameOperation);

                return $lockedUser->refresh();
            },
        );

        $changeRequest->refresh();
        $this->accountLogger->emailChangeConfirmed($user, $changeRequest);
        $this->sendConfirmationNotices($user, $changeRequest);

        return $user;
    }

    /**
     * Keep a completed identity change successful even when a follow-up notice temporarily fails.
     */
    private function sendConfirmationNotices(User $user, UserEmailChangeRequest $changeRequest): void
    {
        try {
            $securityToken = $this->encrypter->decryptString($changeRequest->security_token_ciphertext);
            Notification::route('mail', $changeRequest->old_email)->notify(
                new PublicEmailChangedOldNotification($user, $changeRequest, $securityToken),
            );
            $user->notify(new PublicEmailChangedNewNotification);
        } catch (Throwable $exception) {
            $this->accountLogger->emailChangeNotificationFailed($user, $changeRequest, $exception);
        }
    }

    private function ensureTokenMatches(UserEmailChangeRequest $changeRequest, string $rawToken): void
    {
        if (! hash_equals($changeRequest->confirmation_token_hash, hash('sha256', $rawToken))) {
            throw new EmailChangeTokenInvalidException;
        }
    }

    private function ensurePending(UserEmailChangeRequest $changeRequest): void
    {
        if ($changeRequest->status !== EmailChangeRequestStatus::Pending) {
            throw new EmailChangeTokenInvalidException;
        }
    }

    private function ensureCurrentEmailMatches(User $user, UserEmailChangeRequest $changeRequest): void
    {
        if (strcasecmp((string) $user->email, $changeRequest->old_email) !== 0) {
            throw ValidationException::withMessages([
                'email' => __('The account email changed after this request was created.'),
            ]);
        }
    }

    private function ensureNewEmailAvailable(User $user, UserEmailChangeRequest $changeRequest): void
    {
        if (User::query()
            ->where('email', strtolower($changeRequest->new_email))
            ->whereKeyNot($user->getKey())
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'email' => __('The requested email address is no longer available.'),
            ]);
        }
    }
}
