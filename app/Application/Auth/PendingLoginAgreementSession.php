<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\User;

final class PendingLoginAgreementSession
{
    private const string USER_ID_KEY = 'public_login_pending_agreement_user_id';

    /**
     * Remember the verified account that must accept required agreements before login can continue.
     */
    public function remember(User $user): void
    {
        session()->put(self::USER_ID_KEY, (int) $user->getKey());
    }

    /**
     * Resolve the pending account from session state without authenticating it.
     */
    public function user(): ?User
    {
        $userId = session()->get(self::USER_ID_KEY);

        if (! is_int($userId)) {
            return null;
        }

        /** @var User|null $user */
        $user = User::query()->find($userId);

        return $user;
    }

    /**
     * Forget the pending account after agreements are accepted or the flow becomes invalid.
     */
    public function forget(): void
    {
        session()->forget(self::USER_ID_KEY);
    }
}
