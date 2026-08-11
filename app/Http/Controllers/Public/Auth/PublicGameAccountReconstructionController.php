<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\AccountActivityLogger;
use App\Application\Auth\Exceptions\PublicAuthRateLimitExceededException;
use App\Application\GameAccount\CompleteGameAccountReconstruction;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkExpiredException;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkInvalidException;
use App\Application\GameAccount\GameAccountReconstructionRateLimiter;
use App\Application\GameAccount\Notifications\GameAccountReconstructionCompletedNotification;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.LongClassName")
 */
final class PublicGameAccountReconstructionController extends PublicThemeController
{
    /**
     * Reconstruct the account only on POST, then report the outcome on the same page.
     *
     * Driver, transport, and permission failures render a bounded message: the page must never expose a
     * database host, query, or stack trace to a public visitor.
     */
    public function __invoke(
        string $token,
        Request $request,
        ResolveThemeView $themeViews,
        GameAccountReconstructionRateLimiter $rateLimiter,
        CompleteGameAccountReconstruction $reconstruction,
        AccountActivityLogger $activityLogger,
    ): View {
        $errorMessage = null;
        $isReconstructed = false;
        $accountName = null;

        $validatedInput = Validator::make($request->all(), [
            'password' => ['required', 'confirmed', new Password(8)],
        ])->validate();

        try {
            $rateLimiter->hitCompletion($request->ip(), $token);
            $accountName = $reconstruction->requireUsableRecord($token)->account_name;
            $user = $reconstruction->complete($token, (string) $validatedInput['password']);
            $isReconstructed = true;
            $activityLogger->gameAccountReconstructed($user);
            $user->notify(new GameAccountReconstructionCompletedNotification);
        } catch (
            PublicAuthRateLimitExceededException
            |GameAccountReconstructionLinkExpiredException
            |GameAccountReconstructionLinkInvalidException $exception
        ) {
            $errorMessage = $exception->getMessage();
        } catch (GameAccountOperationException $exception) {
            $errorMessage = 'The game server is unavailable right now. Reopen the link and try again later.';
            report($exception);
        } catch (Throwable $exception) {
            report($exception);
            $errorMessage = 'Unable to reconstruct the account right now.';
        }

        return $this->renderThemePage($themeViews, 'auth.reconstruct-account', [
            'token' => $token,
            'accountName' => $accountName,
            'errorMessage' => $errorMessage,
            'isReconstructed' => $isReconstructed,
        ]);
    }
}
