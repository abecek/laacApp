<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserLoginEvent;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class PublicAccountSecurityController extends PublicThemeController
{
    /**
     * Render the authenticated account security area.
     */
    public function __invoke(
        Request $request,
        ResolveThemeView $themeViews,
        PublicAuthConfiguration $authConfig,
    ): View {
        /** @var User $user */
        $user = $request->user();

        return $this->renderThemePage($themeViews, 'account.security', [
            'user' => $user,
            'pendingRecoveryKeyChange' => $this->pendingRecoveryKeyChange($user),
            'recentLoginEvents' => $this->recentLoginEvents($user),
            'loginHistoryEnabled' => $authConfig->publicLoginHistoryEnabled(),
            'recoveryKeyChangeMode' => $authConfig->recoveryKeyChangeMode(),
        ]);
    }

    /**
     * Resolve the current pending recovery-key change for account status display.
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

    /**
     * Load recent login history only for the authenticated public user.
     */
    /**
     * @return Collection<int, UserLoginEvent>
     */
    private function recentLoginEvents(User $user): Collection
    {
        return UserLoginEvent::query()
            ->where('user_id', $user->getKey())
            ->latest('logged_in_at')
            ->limit(10)
            ->get();
    }
}
