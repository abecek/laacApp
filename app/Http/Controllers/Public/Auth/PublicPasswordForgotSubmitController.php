<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\RequestPublicUserPasswordReset;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class PublicPasswordForgotSubmitController extends Controller
{
    /**
     * Accept forgot-password requests with neutral responses to avoid account enumeration.
     *
     * @throws Throwable
     */
    public function __invoke(
        Request $request,
        PublicAuthRateLimiter $rateLimiter,
        RequestPublicUserPasswordReset $passwordReset,
    ): RedirectResponse {
        $validatedInput = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ])->validate();

        try {
            $rateLimiter->hitPasswordResetRequest($request->ip(), (string) $validatedInput['email']);
        } catch (PublicAuthRateLimitExceededException $exception) {
            return back()->withErrors(['email' => $exception->getMessage()])->withInput();
        }

        $message = $passwordReset->request((string) $validatedInput['email']);

        if ($message === RequestPublicUserPasswordReset::ACTIVE_UNVERIFIED_MESSAGE) {
            return back()->withErrors(['email' => $message])->withInput();
        }

        return back()->with('status', $message);
    }
}
