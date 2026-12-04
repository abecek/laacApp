<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Account\ReportRecoveryKeyChangeNotRequested;
use App\Application\GameCharacter\Moderation\ApplySecurityReportHold;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") Verified recovery and security hold stay in one entry point. */
final class PublicRecoveryKeyChangeReportController extends PublicThemeController
{
    /**
     * Show an authenticated confirmation page before creating a recovery-key security ticket.
     *
     * @throws ValidationException
     */
    public function show(
        Request $request,
        UserRecoveryKeyChangeRequest $changeRequest,
        ResolveThemeView $themeViews,
    ): View|RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $this->assertBelongsToAuthenticatedUser($user, $changeRequest);

        $existingOpenTicket = $this->existingOpenTicket(
            $changeRequest,
            SupportTicketPublicAccessMode::AccountUser,
        );

        if ($existingOpenTicket !== null) {
            return redirect()->to(public_route('account.support.show', $existingOpenTicket));
        }

        return $this->renderThemePage($themeViews, 'account.recovery-key-change-report', [
            'changeRequest' => $changeRequest,
            'reportRoute' => public_route('account.security.recovery-key-change.report', $changeRequest),
        ]);
    }

    /**
     * Show a guest-safe confirmation page from a security email token.
     */
    public function showWithToken(
        UserRecoveryKeyChangeRequest $changeRequest,
        string $token,
        ResolveThemeView $themeViews,
        SupportGuestThreadAccessManager $guestLinks,
    ): View|RedirectResponse {
        $this->ensureReportToken($changeRequest, $token);

        $existingOpenTicket = $this->existingOpenTicket(
            $changeRequest,
            SupportTicketPublicAccessMode::ExternalSecurityReporter,
        );

        if ($existingOpenTicket !== null) {
            return $this->redirectToTicket($existingOpenTicket, $guestLinks);
        }

        return $this->renderThemePage($themeViews, 'account.recovery-key-change-report', [
            'changeRequest' => $changeRequest,
            'reportRoute' => public_route('recovery-key.change.report.store', [
                'changeRequest' => $changeRequest,
                'token' => $token,
            ]),
        ]);
    }

    /**
     * Create a recovery-key security support ticket for the authenticated account.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function store(
        Request $request,
        UserRecoveryKeyChangeRequest $changeRequest,
        ReportRecoveryKeyChangeNotRequested $reportAction,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $ticket = $reportAction->report($user, $changeRequest, SupportTicketPublicAccessMode::AccountUser);

        return redirect()
            ->to(public_route('account.support.show', $ticket))
            ->with('status', 'A security support ticket has been created for this recovery key change.');
    }

    /**
     * Create a recovery-key security support ticket from a security email token.
     *
     * @throws Throwable
     */
    public function storeWithToken(
        UserRecoveryKeyChangeRequest $changeRequest,
        string $token,
        ReportRecoveryKeyChangeNotRequested $reportAction,
        SupportGuestThreadAccessManager $guestLinks,
    ): RedirectResponse {
        $this->ensureReportToken($changeRequest, $token);

        /** @var User $user */
        $user = $changeRequest->user()->firstOrFail();
        $ticket = $reportAction->report(
            $user,
            $changeRequest,
            SupportTicketPublicAccessMode::ExternalSecurityReporter,
        );

        app(ApplySecurityReportHold::class)->apply($user, 'recovery-key:'.$changeRequest->id, 'Recovery key security report');

        return $this->redirectToTicket($ticket, $guestLinks);
    }

    /**
     * Keep GET report pages scoped to the authenticated account before rendering details.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function assertBelongsToAuthenticatedUser(User $user, UserRecoveryKeyChangeRequest $changeRequest): void
    {
        if ((int) $changeRequest->user_id === (int) $user->getKey()) {
            return;
        }

        throw ValidationException::withMessages([
            'recoveryKey' => __('This recovery key change request does not belong to your account.'),
        ]);
    }

    private function ensureReportToken(UserRecoveryKeyChangeRequest $changeRequest, string $token): void
    {
        if (! hash_equals((string) $changeRequest->getRawOriginal('report_token_hash'), hash('sha256', $token))) {
            abort(404);
        }
    }

    /**
     * Reuse only open reports; terminal tickets should not swallow later security reports.
     */
    private function existingOpenTicket(
        UserRecoveryKeyChangeRequest $changeRequest,
        SupportTicketPublicAccessMode $accessMode,
    ): ?SupportTicket {
        if ($changeRequest->cancellation_support_ticket_id === null) {
            return null;
        }

        /** @var SupportTicket|null $ticket */
        $ticket = $changeRequest->cancellationSupportTicket()->first();

        if ($ticket === null || ! $ticket->status->isOpen() || $ticket->public_access_mode !== $accessMode) {
            return null;
        }

        return $ticket;
    }

    /**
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
