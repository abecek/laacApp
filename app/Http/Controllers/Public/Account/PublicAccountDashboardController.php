<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicAccountDashboardController extends PublicThemeController
{
    /**
     * Render the authenticated public account dashboard foundation.
     */
    public function __invoke(Request $request, ResolveThemeView $themeViews): View
    {
        /** @var User $user */
        $user = $request->user();

        return $this->renderThemePage($themeViews, 'account.dashboard', [
            'user' => $user,
            'pendingRecoveryKeyChange' => $this->pendingRecoveryKeyChange($user),
        ]);
    }

    /**
     * Resolve the current pending recovery-key change for compact dashboard status.
     */
    private function pendingRecoveryKeyChange(User $user): ?UserRecoveryKeyChangeRequest
    {
        /** @var UserRecoveryKeyChangeRequest|null $changeRequest */
        $changeRequest = $user->recoveryKeyChangeRequests()
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->latest('requested_at')
            ->first();

        return $changeRequest;
    }
}
