<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\ConfirmPublicUserEmailChange;
use App\Application\Auth\Exceptions\EmailChangeTokenExpiredException;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\Auth\LogoutCurrentPublicUserSession;
use App\Application\Auth\PublicAuthRateLimiter;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserEmailChangeRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PublicEmailChangeConfirmController extends PublicThemeController
{
    /**
     * Apply the new verified identity only after an explicit POST.
     */
    public function __invoke(
        UserEmailChangeRequest $emailChangeRequest,
        string $token,
        Request $request,
        ResolveThemeView $themeViews,
        PublicAuthRateLimiter $rateLimiter,
        ConfirmPublicUserEmailChange $emailChange,
        LogoutCurrentPublicUserSession $logoutCurrentSession,
    ): View {
        $errorMessage = null;
        $isConfirmed = false;

        try {
            $rateLimiter->hitEmailChangeConfirm($request->ip(), (int) $emailChangeRequest->getKey(), $token);
            $confirmedUser = $emailChange->confirm($emailChangeRequest, $token);
            $logoutCurrentSession->logoutIfAuthenticatedAs($confirmedUser, $request);
            $isConfirmed = true;
        } catch (
            PublicAuthRateLimitExceededException
            |EmailChangeTokenExpiredException
            |EmailChangeTokenInvalidException
            |ValidationException $exception
        ) {
            $errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            $emailChange->recordFailure($emailChangeRequest, $exception);
            $errorMessage = 'Unable to confirm the email change right now.';
        }

        return $this->renderThemePage($themeViews, 'auth.email-change-confirm', [
            'emailChangeRequest' => $emailChangeRequest->refresh(),
            'token' => $token,
            'errorMessage' => $errorMessage,
            'isConfirmed' => $isConfirmed,
        ]);
    }
}
