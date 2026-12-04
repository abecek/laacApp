<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Auth\CancelPublicTwoFactorReset;
use App\Application\GameCharacter\Moderation\ApplySecurityReportHold;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserTwoFactorResetRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** @SuppressWarnings("PHPMD.LongClassName") */
final class PublicTwoFactorResetCancellationController extends PublicThemeController
{
    public function show(
        UserTwoFactorResetRequest $resetRequest,
        string $token,
        CancelPublicTwoFactorReset $canceller,
        ResolveThemeView $themeViews,
    ): View {
        abort_unless($canceller->tokenIsValid($resetRequest, $token), 404);

        return $this->renderThemePage($themeViews, 'auth.two-factor-reset-cancel', [
            'resetRequest' => $resetRequest,
            'token' => $token,
        ]);
    }

    public function store(
        UserTwoFactorResetRequest $resetRequest,
        string $token,
        CancelPublicTwoFactorReset $canceller,
    ): RedirectResponse {
        abort_unless($canceller->cancel($resetRequest, $token), 404);
        app(ApplySecurityReportHold::class)->apply(
            $resetRequest->user()->firstOrFail(), 'two-factor-reset:'.$resetRequest->id,
            'Two-factor reset security report',
        );

        return redirect()->to(public_route('login.show'))->with(
            'status',
            __('The pending two-factor reset was cancelled.'),
        );
    }
}
