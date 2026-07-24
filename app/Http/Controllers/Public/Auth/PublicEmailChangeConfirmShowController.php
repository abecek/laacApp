<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\ConfirmPublicUserEmailChange;
use App\Application\Auth\Exceptions\EmailChangeTokenExpiredException;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserEmailChangeRequest;
use Illuminate\Contracts\View\View;

final class PublicEmailChangeConfirmShowController extends PublicThemeController
{
    /**
     * Render a confirmation screen without changing the account from GET.
     */
    public function __invoke(
        UserEmailChangeRequest $emailChangeRequest,
        string $token,
        ResolveThemeView $themeViews,
        ConfirmPublicUserEmailChange $emailChange,
    ): View {
        $errorMessage = null;

        try {
            $emailChange->ensureCanConfirm($emailChangeRequest, $token);
        } catch (EmailChangeTokenExpiredException|EmailChangeTokenInvalidException $exception) {
            $errorMessage = $exception->getMessage();
        }

        return $this->renderThemePage($themeViews, 'auth.email-change-confirm', [
            'emailChangeRequest' => $emailChangeRequest,
            'token' => $token,
            'errorMessage' => $errorMessage,
            'isConfirmed' => false,
        ]);
    }
}
