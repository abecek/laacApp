<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\EmailChangeTokenExpiredException;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\Auth\Notifications\PublicEmailChangedNewNotification;
use App\Application\Auth\Notifications\PublicEmailChangedOldNotification;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserEmailVerificationToken;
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

                $lockedUser->forceFill([
                    'email' => strtolower($lockedRequest->new_email),
                    'email_verified_at' => now(),
                    'remember_token' => Str::random(60),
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

                return $lockedUser->refresh();
            },
        );

        $changeRequest->refresh();
        $securityToken = $this->encrypter->decryptString($changeRequest->security_token_ciphertext);
        Notification::route('mail', $changeRequest->old_email)->notify(
            new PublicEmailChangedOldNotification($user, $changeRequest, $securityToken),
        );
        $user->notify(new PublicEmailChangedNewNotification);
        $this->accountLogger->emailChangeConfirmed($user, $changeRequest);

        return $user;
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
                'email' => 'The account email changed after this request was created.',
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
                'email' => 'The requested email address is no longer available.',
            ]);
        }
    }
}
