<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LogicException;

final class PublicLogoutController extends Controller
{
    /**
     * Destroy the public session login state and rotate session security tokens.
     */
    public function __invoke(Request $request, AuthFactory $authFactory): RedirectResponse
    {
        $guard = $authFactory->guard('web');

        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('The public web guard must be a stateful session guard.');
        }

        $guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
