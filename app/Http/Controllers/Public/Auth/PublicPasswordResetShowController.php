<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Auth\ResetPublicUserPassword;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Throwable;

final class PublicPasswordResetShowController extends PublicThemeController
{
    /**
     * Show the guest reset form without changing the password from a GET email link.
     */
    public function __invoke(
        User $user,
        string $token,
        ResolveThemeView $themeViews,
        ResetPublicUserPassword $resetPassword,
        AccountActivityLogger $activityLogger,
    ): View {
        $errorMessage = null;

        try {
            $resetPassword->ensureTokenCanBeUsed($user, $token);
        } catch (PasswordTokenExpiredException|PasswordTokenInvalidException $exception) {
            $errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            $activityLogger->passwordResetPageFailed($user, $exception);
            $errorMessage = 'Unable to open the password reset form right now.';
        }

        return $this->renderThemePage($themeViews, 'auth.reset-password', [
            'resetUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
        ]);
    }
}
