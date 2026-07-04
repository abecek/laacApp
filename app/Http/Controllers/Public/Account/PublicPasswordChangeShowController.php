<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Auth\ConfirmPublicUserPasswordChange;
use App\Application\Auth\Exceptions\PasswordTokenExpiredException;
use App\Application\Auth\Exceptions\PasswordTokenInvalidException;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;

final class PublicPasswordChangeShowController extends PublicThemeController
{
    /**
     * Show a confirmation screen without mutating the password from a GET email link.
     */
    public function __invoke(
        User $user,
        string $token,
        ResolveThemeView $themeViews,
        ConfirmPublicUserPasswordChange $passwordChange,
    ): View {
        $errorMessage = null;

        try {
            $passwordChange->ensureTokenCanBeConfirmed($user, $token);
        } catch (PasswordTokenExpiredException|PasswordTokenInvalidException|\DateMalformedStringException $exception) {
            $errorMessage = $exception->getMessage();
        }

        return $this->renderThemePage($themeViews, 'account.password.confirm', [
            'confirmationUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
        ]);
    }
}
