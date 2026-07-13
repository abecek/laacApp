<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Account\ReportRecoveryKeyChangeNotRequested;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PublicRecoveryKeyChangeReportController extends Controller
{
    /**
     * Create a password-security support ticket for a pending recovery-key change.
     *
     * @throws Throwable
     * @throws ValidationException
     */
    public function __invoke(
        Request $request,
        UserRecoveryKeyChangeRequest $changeRequest,
        ReportRecoveryKeyChangeNotRequested $reportAction,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $ticket = $reportAction->report($user, $changeRequest);

        return redirect()
            ->route('account.support.show', $ticket)
            ->with('status', 'A security support ticket has been created for this recovery key change.');
    }
}
