<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Notifications\PublicTwoFactorChangedNotification;
use App\Domain\Auth\PublicTwoFactorResetStatus;
use App\Models\Auth\UserTwoFactorResetRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Throwable;

final readonly class ActivatePendingPublicTwoFactorResets
{
    public function __construct(
        private PublicTwoFactorConfiguration $configuration,
        private DatabaseManager $database,
        private AccountActivityLogger $logger,
    ) {}

    /** @return array{processed: int, completed: int, skipped: int, failed: int} */
    public function activateBatch(): array
    {
        $summary = ['processed' => 0, 'completed' => 0, 'skipped' => 0, 'failed' => 0];

        $requests = UserTwoFactorResetRequest::query()
            ->where('status', PublicTwoFactorResetStatus::Pending)
            ->where('activates_at', '<=', now())
            ->orderBy('activates_at')
            ->limit($this->configuration->resetBatchSize())
            ->get();

        foreach ($requests as $request) {
            $summary['processed']++;

            try {
                $this->activateOne($request) ? $summary['completed']++ : $summary['skipped']++;
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->logger->publicTwoFactorResetActivationFailed((int) $request->getKey(), $exception);
            }
        }

        return $summary;
    }

    private function activateOne(UserTwoFactorResetRequest $request): bool
    {
        $user = $this->database->connection('app')->transaction(function () use ($request): ?User {
            /** @var UserTwoFactorResetRequest|null $lockedRequest */
            $lockedRequest = UserTwoFactorResetRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest instanceof UserTwoFactorResetRequest
                || $lockedRequest->getRawOriginal('status') !== PublicTwoFactorResetStatus::Pending->value
                || $lockedRequest->activates_at->isFuture()
            ) {
                return null;
            }

            /** @var User|null $lockedUser */
            $lockedUser = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->first();

            if (! $lockedUser instanceof User || ! $lockedUser->hasPublicTwoFactorAuthentication()) {
                $lockedRequest->forceFill([
                    'status' => PublicTwoFactorResetStatus::Cancelled,
                    'cancelled_at' => now(),
                ])->save();

                return null;
            }

            $now = now();
            $lockedUser->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_verified_timestep' => null,
                'two_factor_enabled_at' => null,
                'two_factor_confirmed_at' => null,
                'auth_session_version' => ((int) $lockedUser->auth_session_version) + 1,
            ])->save();
            $lockedRequest->forceFill([
                'status' => PublicTwoFactorResetStatus::Completed,
                'completed_at' => $now,
            ])->save();

            return $lockedUser;
        });

        if (! $user instanceof User) {
            return false;
        }

        $this->logger->publicTwoFactorResetCompleted($user, 'recovery_key');

        try {
            $user->notify(new PublicTwoFactorChangedNotification('recovery_key_reset'));
        } catch (Throwable $exception) {
            $this->logger->publicTwoFactorNotificationFailed($user, 'recovery_key_reset', $exception);
        }

        return true;
    }
}
