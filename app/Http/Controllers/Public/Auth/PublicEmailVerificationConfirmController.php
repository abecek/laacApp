<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\Exceptions\EmailAlreadyVerifiedException;
use App\Application\Auth\Exceptions\EmailVerificationTokenExpiredException;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\VerifyEmailAndActivateGameAccount;
use App\Application\GameAccount\ActivatePendingGameAccountCredentials;
use App\Application\GameAccount\GameAccountActivationRateLimiter;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class PublicEmailVerificationConfirmController extends PublicThemeController
{
    /** Verify the current password before consuming the email token and activating the reserved game credential. */
    public function __invoke(
        User $user,
        string $token,
        Request $request,
        ResolveThemeView $themeViews,
        GameAccountActivationRateLimiter $rateLimiter,
        VerifyEmailAndActivateGameAccount $verification,
        ActivatePendingGameAccountCredentials $gameCredentials,
    ): View {
        $validatedInput = Validator::make($request->all(), [
            'password' => ['required', 'string', 'max:255'],
        ])->validate();

        try {
            $rateLimiter->hitEmailVerification($request->ip(), (int) $user->getKey(), $token);
            $result = $verification->verify($user, $token, (string) $validatedInput['password']);
        } catch (EmailAlreadyVerifiedException) {
            return $this->renderThemePage($themeViews, 'auth.email-verified', [
                'gameAccountActivationPending' => $gameCredentials->isPending($user),
            ]);
        } catch (EmailVerificationTokenExpiredException) {
            return $this->invalidLink($themeViews, 'This activation link has expired.');
        } catch (EmailVerificationTokenInvalidException) {
            return $this->invalidLink($themeViews, 'This activation link is invalid or has already been used.');
        } catch (PublicAuthRateLimitExceededException $exception) {
            return $this->confirmationPage($themeViews, $user, $token, $exception->getMessage());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->confirmationPage(
                $themeViews,
                $user,
                $token,
                'Unable to verify this account right now. Please try again later.',
            );
        }

        return $this->renderThemePage($themeViews, 'auth.email-verified', [
            'gameAccountActivationPending' => $result->activationPending,
        ]);
    }

    private function invalidLink(ResolveThemeView $themeViews, string $message): View
    {
        return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
            'verificationMessage' => $message,
        ]);
    }

    private function confirmationPage(
        ResolveThemeView $themeViews,
        User $user,
        string $token,
        string $errorMessage,
    ): View {
        return $this->renderThemePage($themeViews, 'auth.email-verification-confirm', [
            'verificationUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
        ]);
    }
}
