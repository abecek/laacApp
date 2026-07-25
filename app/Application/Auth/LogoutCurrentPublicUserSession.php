<?php

declare(strict_types=1);

namespace App\Application\Auth;

use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;

final readonly class LogoutCurrentPublicUserSession
{
    public function __construct(
        private AuthFactory $authFactory,
    ) {}

    /**
     * End this browser session only when it belongs to the supplied public identity.
     */
    public function logoutIfAuthenticatedAs(User $user, Request $request): void
    {
        $guard = $this->authFactory->guard('web');
        $authenticatedUser = $guard->user();

        if (
            ! $guard instanceof StatefulGuard
            || ! $authenticatedUser instanceof User
            || (int) $authenticatedUser->getKey() !== (int) $user->getKey()
        ) {
            return;
        }

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
