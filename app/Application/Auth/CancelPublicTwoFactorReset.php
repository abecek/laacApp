<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Domain\Auth\PublicTwoFactorResetStatus;
use App\Models\Auth\UserTwoFactorResetRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use SensitiveParameter;

final readonly class CancelPublicTwoFactorReset
{
    public function __construct(
        private DatabaseManager $database,
        private AccountActivityLogger $logger,
    ) {}

    public function tokenIsValid(
        UserTwoFactorResetRequest $request,
        #[SensitiveParameter] string $token,
    ): bool {
        return $request->getRawOriginal('status') === PublicTwoFactorResetStatus::Pending->value
            && hash_equals((string) $request->getRawOriginal('security_token_hash'), hash('sha256', $token));
    }

    public function cancel(
        UserTwoFactorResetRequest $request,
        #[SensitiveParameter] string $token,
    ): bool {
        $cancelled = $this->database->connection('app')->transaction(function () use ($request, $token): bool {
            /** @var UserTwoFactorResetRequest|null $locked */
            $locked = UserTwoFactorResetRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();

            if (! $locked instanceof UserTwoFactorResetRequest || ! $this->tokenIsValid($locked, $token)) {
                return false;
            }

            $locked->forceFill([
                'status' => PublicTwoFactorResetStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            return true;
        });

        $user = $request->user;

        if ($cancelled && $user instanceof User) {
            $this->logger->publicTwoFactorResetCancelled($user, (int) $request->getKey());
        }

        return $cancelled;
    }
}
