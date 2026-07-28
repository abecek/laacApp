<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\EndGuardSession;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicLogoutController extends Controller
{
    /**
     * End the public login and rotate session security tokens, leaving a concurrent admin login untouched.
     */
    public function __invoke(
        Request $request,
        EndGuardSession $endGuardSession,
        AccountActivityLogger $accountLogger,
    ): RedirectResponse {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            $accountLogger->publicLogout($user, $request->ip());
        }

        $endGuardSession->end('web', $request->session());

        return redirect()->to(public_route('home'));
    }
}
