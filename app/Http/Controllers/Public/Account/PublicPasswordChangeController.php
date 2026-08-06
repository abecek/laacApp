<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\ConfirmPublicUserPasswordChange;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class PublicPasswordChangeController extends PublicThemeController
{
    /**
     * Apply the pending password change only after the user submits the confirmation form.
     *
     * @throws Throwable
     */
    public function __invoke(
        User $user,
        string $token,
        Request $request,
        ResolveThemeView $themeViews,
        PublicAuthRateLimiter $rateLimiter,
        ConfirmPublicUserPasswordChange $passwordChange,
        AccountActivityLogger $activityLogger,
    ): View {
        $errorMessage = null;
        $isConfirmed = false;

        $validatedInput = Validator::make($request->all(), [
            'password' => ['required', new Password(8)],
        ])->validate();

        try {
            $rateLimiter->hitPasswordChangeConfirm($request->ip(), (int) $user->getKey(), $token);
            $passwordChange->confirm($user, $token, (string) $validatedInput['password'], $request);
            $isConfirmed = true;
        } catch (
            PublicAuthRateLimitExceededException|PasswordTokenExpiredException|PasswordTokenInvalidException $exception
        ) {
            $errorMessage = $exception->getMessage();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $activityLogger->passwordChangeConfirmationFailed($user, $exception);
            $errorMessage = 'Unable to confirm the password change right now.';
        }

        return $this->renderThemePage($themeViews, 'account.password.confirm', [
            'confirmationUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
            'isConfirmed' => $isConfirmed,
        ]);
    }
}
