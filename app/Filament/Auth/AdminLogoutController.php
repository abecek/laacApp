<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Application\Auth\EndGuardSession;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Illuminate\Contracts\Session\Session;

/**
 * Panel logout that ends only the admin identity.
 *
 * Filament's own controller calls `Session::invalidate()`, which flushes the whole session. The panel shares one
 * session cookie with the public site here, so that would also sign out a public user browsing in the same browser.
 */
final class AdminLogoutController
{
    public function __construct(
        private readonly EndGuardSession $endGuardSession,
        private readonly Session $session,
    ) {}

    public function __invoke(): LogoutResponse
    {
        $this->endGuardSession->end('admin', $this->session);

        return app(LogoutResponse::class);
    }
}
