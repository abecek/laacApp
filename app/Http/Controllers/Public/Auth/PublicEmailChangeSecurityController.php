<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\ReportEmailChangeNotRequested;
use App\Application\Auth\CancelPublicUserEmailChange;
use App\Application\Auth\Exceptions\EmailChangeTokenInvalidException;
use App\Application\GameCharacter\Moderation\ApplySecurityReportHold;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Verified recovery and security hold stay in one entry point. */
final class PublicEmailChangeSecurityController extends PublicThemeController
{
    public function show(
        UserEmailChangeRequest $emailChangeRequest,
        string $token,
        ResolveThemeView $themeViews,
        CancelPublicUserEmailChange $cancelEmailChange,
        SupportGuestThreadAccessManager $guestLinks,
    ): View|RedirectResponse {
        try {
            $cancelEmailChange->ensureSecurityToken($emailChangeRequest, $token);
        } catch (EmailChangeTokenInvalidException) {
            abort(404);
        }

        if ($emailChangeRequest->support_ticket_id !== null) {
            return $this->redirectToTicket($emailChangeRequest->supportTicket()->firstOrFail(), $guestLinks);
        }

        return $this->renderThemePage($themeViews, 'auth.email-change-security', [
            'emailChangeRequest' => $emailChangeRequest,
            'token' => $token,
            'errorMessage' => null,
            'isCancelled' => false,
        ]);
    }

    /**
     * Cancel a pending request or report a confirmed change through the old-mailbox token.
     *
     * @throws Throwable
     */
    public function store(
        UserEmailChangeRequest $emailChangeRequest,
        string $token,
        ResolveThemeView $themeViews,
        CancelPublicUserEmailChange $cancelEmailChange,
        ReportEmailChangeNotRequested $reportEmailChange,
        SupportGuestThreadAccessManager $guestLinks,
    ): View|RedirectResponse {
        try {
            $cancelEmailChange->ensureSecurityToken($emailChangeRequest, $token);
        } catch (EmailChangeTokenInvalidException) {
            abort(404);
        }

        if ($emailChangeRequest->status === EmailChangeRequestStatus::Confirmed) {
            $ticket = $reportEmailChange->report($emailChangeRequest);
            app(ApplySecurityReportHold::class)->apply(
                $emailChangeRequest->user()->firstOrFail(), 'email-change:'.$emailChangeRequest->id,
                'Email change security report',
            );

            return $this->redirectToTicket($ticket, $guestLinks);
        }

        try {
            $cancelEmailChange->cancelWithToken($emailChangeRequest, $token);
        } catch (ValidationException $exception) {
            return $this->renderThemePage($themeViews, 'auth.email-change-security', [
                'emailChangeRequest' => $emailChangeRequest->refresh(),
                'token' => $token,
                'errorMessage' => $exception->getMessage(),
                'isCancelled' => false,
            ]);
        }

        app(ApplySecurityReportHold::class)->apply(
            $emailChangeRequest->user()->firstOrFail(),
            'email-change:'.$emailChangeRequest->id,
            'Email change security report',
        );

        return $this->renderThemePage($themeViews, 'auth.email-change-security', [
            'emailChangeRequest' => $emailChangeRequest->refresh(),
            'token' => $token,
            'errorMessage' => null,
            'isCancelled' => true,
        ]);
    }

    /**
     * Issue a guest thread link without trusting any current public-account session.
     *
     * @throws Throwable
     */
    private function redirectToTicket(
        SupportTicket $ticket,
        SupportGuestThreadAccessManager $guestLinks,
    ): RedirectResponse {
        $link = $guestLinks->issueExternalAccessForTicket($ticket);

        return redirect()->to(public_route('support.thread.show', [
            'ticket' => $ticket,
            'token' => $link->rawToken,
        ]));
    }
}
