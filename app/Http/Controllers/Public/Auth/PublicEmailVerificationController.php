<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\Exceptions\EmailAlreadyVerifiedException;
use App\Application\Auth\Exceptions\EmailVerificationTokenExpiredException;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Application\Auth\VerifyPublicUserEmail;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Throwable;

final class PublicEmailVerificationController extends PublicThemeController
{
    /**
     * Verify a public user's email address using a one-time token from the activation link.
     *
     * @throws Throwable
     */
    public function __invoke(
        User $user,
        string $token,
        VerifyPublicUserEmail $verifyEmail,
        ResolveThemeView $themeViews,
    ): View {
        try {
            $verifyEmail->verify($user, $token);
        } catch (EmailAlreadyVerifiedException) {
            return $this->renderThemePage($themeViews, 'auth.email-verified');
        } catch (EmailVerificationTokenExpiredException) {
            return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
                'verificationMessage' => 'This activation link has expired.',
            ]);
        } catch (EmailVerificationTokenInvalidException) {
            return $this->renderThemePage($themeViews, 'auth.email-verification-invalid', [
                'verificationMessage' => 'This activation link is invalid or has already been used.',
            ]);
        }

        return $this->renderThemePage($themeViews, 'auth.email-verified');
    }
}
