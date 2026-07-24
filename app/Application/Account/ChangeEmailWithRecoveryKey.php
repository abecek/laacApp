<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Notifications\RecoveryKeyEmailChangedNewNotification;
use App\Application\Account\Notifications\RecoveryKeyEmailChangedOldNotification;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\SendPublicUserEmailVerification;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Auth\UserRecoveryKeyEmailChange;
use App\Models\User;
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
final readonly class ChangeEmailWithRecoveryKey
{
    public function __construct(
        private Hasher $hasher,
        private DatabaseManager $database,
        private PublicAuthRateLimiter $rateLimiter,
        private PublicAuthConfiguration $authConfig,
        private SendPublicUserEmailVerification $sendVerification,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Change the account email after a valid recovery key and prepare a report link for the old mailbox.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function change(
        string $recoveryKey,
        string $newEmail,
        ?string $ipAddress,
        ?string $userAgent,
    ): UserRecoveryKeyEmailChange {
        $normalizedKey = $this->normalizeRecoveryKey($recoveryKey);
        $normalizedNewEmail = strtolower(trim($newEmail));

        $this->rateLimiter->hitRecoveryKeyEmailChange($ipAddress, $normalizedKey);
        $this->validateInput($normalizedKey, $normalizedNewEmail);

        $user = $this->findEligibleUserByRecoveryKey($normalizedKey);
        $this->ensureRecoveryKeyCanBeUsed($user);

        if (strcasecmp((string) $user->email, $normalizedNewEmail) === 0) {
            throw ValidationException::withMessages([
                'newEmail' => 'The new email address must be different from the current account email.',
            ]);
        }

        if (User::query()->where('email', $normalizedNewEmail)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'newEmail' => 'This email address is already used by another account.',
            ]);
        }

        $oldEmail = (string) $user->email;
        /** @var Carbon $changedAt */
        $changedAt = now();
        $reportToken = bin2hex(random_bytes(32));

        /** @var UserRecoveryKeyEmailChange $emailChange */
        $emailChange = $this->database->connection('app')->transaction(
            function () use (
                $user,
                $oldEmail,
                $normalizedNewEmail,
                $changedAt,
                $ipAddress,
                $userAgent,
                $reportToken,
            ): UserRecoveryKeyEmailChange {
                $user->forceFill([
                    'email' => $normalizedNewEmail,
                    'email_verified_at' => null,
                    'recovery_key_last_used_at' => $changedAt,
                ])->save();

                UserEmailChangeRequest::query()
                    ->where('user_id', $user->getKey())
                    ->where('status', EmailChangeRequestStatus::Pending)
                    ->update([
                        'status' => EmailChangeRequestStatus::Cancelled,
                        'cancelled_at' => $changedAt,
                    ]);

                return UserRecoveryKeyEmailChange::query()->create([
                    'user_id' => $user->getKey(),
                    'old_email' => $oldEmail,
                    'new_email' => $normalizedNewEmail,
                    'report_token_hash' => $this->hashReportToken($reportToken),
                    'changed_at' => $changedAt,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent,
                    'support_ticket_id' => null,
                    'reported_at' => null,
                ]);
            },
        );

        $user->refresh();
        $reportUrl = route('recovery-key.email-change.report.show', [
            'emailChange' => $emailChange,
            'token' => $reportToken,
        ]);

        Notification::route('mail', $oldEmail)->notify(new RecoveryKeyEmailChangedOldNotification(
            $user,
            $oldEmail,
            $normalizedNewEmail,
            $changedAt,
            $reportUrl,
        ));
        $user->notify(new RecoveryKeyEmailChangedNewNotification($oldEmail, $changedAt));
        $this->sendVerification->send($user);
        $this->accountLogger->recoveryKeyEmailChanged($user, $oldEmail, $changedAt, $ipAddress);

        return $emailChange;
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

    private function hashReportToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function normalizeRecoveryKey(string $recoveryKey): string
    {
        return strtoupper(trim($recoveryKey));
    }
}
