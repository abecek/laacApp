<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Auth\ResetPublicUserPassword;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class PublicPasswordResetController extends PublicThemeController
{
    /**
     * Apply the guest password reset only after validating a POSTed new password.
     *
     * @throws Throwable
     */
    public function __invoke(
        User $user,
        string $token,
        Request $request,
        ResolveThemeView $themeViews,
        PublicAuthRateLimiter $rateLimiter,
        ResetPublicUserPassword $resetPassword,
        AccountActivityLogger $activityLogger,
    ): View {
        $errorMessage = null;
        $isReset = false;

        $validatedInput = Validator::make($request->all(), [
            'password' => ['required', 'confirmed', new Password(8)],
        ])->validate();

        try {
            $rateLimiter->hitPasswordResetSubmit($request->ip(), (int) $user->getKey(), $token);
            $resetPassword->reset($user, $token, (string) $validatedInput['password']);
            $isReset = true;
        } catch (PublicAuthRateLimitExceededException|PasswordTokenExpiredException|PasswordTokenInvalidException $e) {
            $errorMessage = $e->getMessage();
        } catch (Throwable $exception) {
            $activityLogger->passwordResetPageFailed($user, $exception);
            $errorMessage = 'Unable to reset the password right now.';
        }

        return $this->renderThemePage($themeViews, 'auth.reset-password', [
            'resetUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
            'isReset' => $isReset,
        ]);
    }
}
