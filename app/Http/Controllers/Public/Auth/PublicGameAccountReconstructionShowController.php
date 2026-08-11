<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\GameAccount\CompleteGameAccountReconstruction;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkExpiredException;
use App\Application\GameAccount\Exceptions\GameAccountReconstructionLinkInvalidException;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Throwable;

/** @SuppressWarnings("PHPMD.LongClassName") */
final class PublicGameAccountReconstructionShowController extends PublicThemeController
{
    /**
     * Render the reconstruction form without consuming the link or changing any identity.
     *
     * The expired and invalid cases render distinct copy so a player who simply waited too long is not
     * told their account cannot be recovered.
     */
    public function __invoke(
        string $token,
        ResolveThemeView $themeViews,
        CompleteGameAccountReconstruction $reconstruction,
    ): View {
        $errorMessage = null;
        $accountName = null;

        try {
            $accountName = $reconstruction->requireUsableRecord($token)->account_name;
        } catch (GameAccountReconstructionLinkExpiredException $exception) {
            $errorMessage = $exception->getMessage().' Request a new one or contact support.';
        } catch (GameAccountReconstructionLinkInvalidException $exception) {
            $errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $errorMessage = 'Unable to open the reconstruction link right now.';
        }

        return $this->renderThemePage($themeViews, 'auth.reconstruct-account', [
            'token' => $token,
            'accountName' => $accountName,
            'errorMessage' => $errorMessage,
            'isReconstructed' => false,
        ]);
    }
}
