<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Account\ReportRecoveryKeyEmailChangeNotRequested;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserRecoveryKeyEmailChange;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Throwable;

final class RecoveryEmailReportController extends PublicThemeController
{
    public function show(
        UserRecoveryKeyEmailChange $emailChange,
        string $token,
        ResolveThemeView $themeViews,
        SupportGuestThreadAccessManager $guestLinks,
    ): View|RedirectResponse {
        $this->ensureReportToken($emailChange, $token);

        if ($emailChange->support_ticket_id !== null) {
            return $this->redirectToTicket($emailChange->supportTicket()->firstOrFail(), $guestLinks);
        }

        return $this->renderThemePage($themeViews, 'auth.recovery-key-email-change-report', [
            'emailChange' => $emailChange,
            'token' => $token,
        ]);
    }

    /**
     * @throws Throwable
     */
    public function store(
        UserRecoveryKeyEmailChange $emailChange,
        string $token,
        ReportRecoveryKeyEmailChangeNotRequested $reportEmailChange,
        SupportGuestThreadAccessManager $guestLinks,
    ): RedirectResponse {
        $this->ensureReportToken($emailChange, $token);

        $ticket = $reportEmailChange->report($emailChange);

        return $this->redirectToTicket($ticket, $guestLinks);
    }

    private function ensureReportToken(UserRecoveryKeyEmailChange $emailChange, string $token): void
    {
        if (! hash_equals((string) $emailChange->getRawOriginal('report_token_hash'), hash('sha256', $token))) {
            abort(404);
        }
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
