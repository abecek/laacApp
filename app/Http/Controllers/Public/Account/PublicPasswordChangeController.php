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
use Throwable;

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
        ResolveThemeView $themeViews,
        ConfirmPublicUserPasswordChange $passwordChange,
    ): View {
        $errorMessage = null;
        $isConfirmed = false;

        try {
            $passwordChange->confirm($user, $token);
            $isConfirmed = true;
        } catch (PasswordTokenExpiredException|PasswordTokenInvalidException $exception) {
            $errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            // todo: empty - log entry should be added here
        }

        return $this->renderThemePage($themeViews, 'account.password.confirm', [
            'confirmationUser' => $user,
            'token' => $token,
            'errorMessage' => $errorMessage,
            'isConfirmed' => $isConfirmed,
        ]);
    }
}
