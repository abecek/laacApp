<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Notifications\PublicRecoveryKeyChangeActivatedNotification;
use App\Application\Auth\PublicAuthConfiguration;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.LongClassName")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ActivatePendingPublicUserRecoveryKeyChanges
{
    public function __construct(
        private PublicAuthConfiguration $authConfig,
        private DatabaseManager $database,
        private AccountActivityLogger $accountLogger,
    ) {}

    /**
     * Activate one due batch of pending recovery-key changes.
     *
     * @return array{processed: int, activated: int, skipped: int, failed: int}
     */
    public function activateBatch(): array
    {
        $summary = [
            'processed' => 0,
            'activated' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        $requests = UserRecoveryKeyChangeRequest::query()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->where('activates_at', '<=', now())
            ->orderBy('activates_at')
            ->limit($this->authConfig->recoveryKeyChangeBatchSize())
            ->get();

        foreach ($requests as $request) {
            $summary['processed']++;

            try {
                $this->activateOne($request) ? $summary['activated']++ : $summary['skipped']++;
            } catch (Throwable $exception) {
                $summary['failed']++;
                $this->accountLogger->recoveryKeyChangeActivationFailed((int) $request->getKey(), $exception);
            }
        }

        $this->accountLogger->recoveryKeyChangeActivationBatchFinished($summary);

        return $summary;
    }

    /**
     * Replace the active recovery key only after the pending request is due and still pending.
     *
     * @throws Throwable
     */
    private function activateOne(UserRecoveryKeyChangeRequest $request): bool
    {
        return $this->database->connection('app')->transaction(function () use ($request): bool {
            /** @var UserRecoveryKeyChangeRequest|null $lockedRequest */
            $lockedRequest = UserRecoveryKeyChangeRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedRequest === null ||
                $lockedRequest->getRawOriginal('status') !== RecoveryKeyChangeStatus::Pending->value ||
                $this->activatesAt($lockedRequest)->isFuture()
            ) {
                return false;
            }

            /** @var User|null $user */
            $user = User::query()
                ->whereKey($lockedRequest->user_id)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return false;
            }

            $activatedAt = now();
            $lookupKeyId = $lockedRequest->getRawOriginal('new_recovery_key_lookup_key_id');
            $lookupDigest = $lockedRequest->getRawOriginal('new_recovery_key_lookup_digest');

            if (
                ! is_string($lookupKeyId)
                || $lookupKeyId === ''
                || ! is_string($lookupDigest)
                || preg_match('/^[a-f0-9]{64}$/', $lookupDigest) !== 1
            ) {
                throw new RuntimeException('Pending recovery-key change has no valid lookup material.');
            }

            $user->forceFill([
                'recovery_key_hash' => $lockedRequest->getRawOriginal('new_recovery_key_hash'),
                'recovery_key_lookup_key_id' => $lookupKeyId,
                'recovery_key_lookup_digest' => $lookupDigest,
                'recovery_key_generated_at' => $activatedAt,
                'recovery_key_last_used_at' => null,
                'recovery_key_revoked_at' => null,
            ])->save();

            $lockedRequest->forceFill([
                'status' => RecoveryKeyChangeStatus::Activated,
                'activated_at' => $activatedAt,
            ])->save();

            $reportToken = $this->reportToken($lockedRequest->refresh());

            $user->notify(new PublicRecoveryKeyChangeActivatedNotification($lockedRequest->refresh(), $reportToken));
            $this->accountLogger->recoveryKeyChangeActivated($user, $lockedRequest);

            return true;
        });
    }

    /**
     * Resolve the activation timestamp through Eloquent's casted attribute value.
     */
    private function activatesAt(UserRecoveryKeyChangeRequest $changeRequest): Carbon
    {
        $activatesAt = $changeRequest->getAttribute('activates_at');

        return $activatesAt instanceof Carbon ? $activatesAt : Carbon::parse((string) $activatesAt);
    }

    /**
     * Ensure delayed activation notices can use a guest-safe report link.
     */
    private function reportToken(UserRecoveryKeyChangeRequest $changeRequest): string
    {
        $encryptedToken = $changeRequest->getRawOriginal('report_token_encrypted');

        if (is_string($encryptedToken) && $encryptedToken !== '') {
            return Crypt::decryptString($encryptedToken);
        }

        $token = Str::random(64);
        $changeRequest->forceFill([
            'report_token_hash' => hash('sha256', $token),
            'report_token_encrypted' => Crypt::encryptString($token),
        ])->save();

        return $token;
    }
}
