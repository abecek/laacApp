<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\Exceptions\EmailAlreadyVerifiedException;
use App\Application\Auth\Exceptions\EmailVerificationTokenExpiredException;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Application\Auth\VerifyPublicUserEmail;
use App\Application\GameAccount\ActivatePendingGameAccountCredentials;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Auth\PublicUserStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Throwable;

final class PublicEmailVerificationController extends PublicThemeController
{
    /** Render password confirmation for provisional credentials or keep the standard one-click verification flow. */
    public function __invoke(
        User $user,
        string $token,
        VerifyPublicUserEmail $verifyEmail,
        ActivatePendingGameAccountCredentials $gameCredentials,
        ResolveThemeView $themeViews,
    ): View {
        try {
            if ($user->status !== PublicUserStatus::Banned && $gameCredentials->isPending($user)) {
                $verifyEmail->ensureCanVerify($user, $token);

                return $this->renderThemePage($themeViews, 'auth.email-verification-confirm', [
                    'verificationUser' => $user,
                    'token' => $token,
                    'errorMessage' => null,
                ]);
            }

            $verifyEmail->verify($user, $token);
        } catch (EmailAlreadyVerifiedException) {
            return $this->renderThemePage($themeViews, 'auth.email-verified', [
                'gameAccountActivationPending' => $gameCredentials->isPending($user),
            ]);
        } catch (EmailVerificationTokenExpiredException) {
            return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
                'verificationMessage' => 'This activation link has expired.',
            ]);
        } catch (EmailVerificationTokenInvalidException) {
            return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
                'verificationMessage' => 'This activation link is invalid or has already been used.',
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
                'verificationMessage' => 'Unable to verify this account right now. Please try again later.',
            ]);
        }

        return $this->renderThemePage($themeViews, 'auth.email-verified', [
            'gameAccountActivationPending' => false,
        ]);
    }
}
