<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserEmailChangeHistory;
use App\Models\Auth\UserLoginEvent;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class PublicAccountSecurityController extends PublicThemeController
{
    private const int ACTIVITY_PAGE_SIZE = 5;

    /**
     * Render the authenticated account security area.
     */
    public function __invoke(
        Request $request,
        ResolveThemeView $themeViews,
        PublicAuthConfiguration $authConfig,
        PublicTwoFactorConfiguration $mfaConfig,
    ): View {
        /** @var User $user */
        $user = $request->user();

        return $this->renderThemePage($themeViews, 'account.security', [
            'user' => $user,
            'pendingRecoveryKeyChange' => $this->pendingRecoveryKeyChange($user),
            'loginEvents' => $this->loginEvents($user, $authConfig),
            'recoveryKeyChangeRequests' => $this->recoveryKeyChangeRequests($user),
            'emailChangeHistory' => $this->emailChangeHistory($user),
            'loginHistoryEnabled' => $authConfig->publicLoginHistoryEnabled(),
            'recoveryKeyChangeMode' => $authConfig->recoveryKeyChangeMode(),
            'emailChangeEnabled' => $authConfig->emailChangeEnabled(),
            'publicTwoFactorEnabled' => $mfaConfig->enabled(),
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
     * @return LengthAwarePaginator<int, UserRecoveryKeyChangeRequest>
     */
    private function recoveryKeyChangeRequests(User $user): LengthAwarePaginator
    {
        return UserRecoveryKeyChangeRequest::query()
            ->where('user_id', $user->getKey())
            ->latest('requested_at')
            ->paginate(self::ACTIVITY_PAGE_SIZE, ['*'], 'recovery_key_changes_page')
            ->withQueryString()
            ->fragment('recovery-key-change-requests');
    }

    /**
     * Load paginated login history only for the authenticated public user.
     *
     * @return LengthAwarePaginator<int, UserLoginEvent>
     */
    private function loginEvents(User $user, PublicAuthConfiguration $authConfig): LengthAwarePaginator
    {
        $visibleLoginEventIds = UserLoginEvent::query()
            ->where('user_id', $user->getKey())
            ->latest('logged_in_at')
            ->limit($authConfig->publicLoginHistoryDisplayLimit())
            ->pluck('id')
            ->all();

        return UserLoginEvent::query()
            ->where('user_id', $user->getKey())
            ->whereKey($visibleLoginEventIds)
            ->latest('logged_in_at')
            ->paginate(self::ACTIVITY_PAGE_SIZE, ['*'], 'login_activity_page')
            ->withQueryString()
            ->fragment('recent-login-activity');
    }

    /**
     * @return LengthAwarePaginator<int, UserEmailChangeHistory>
     */
    private function emailChangeHistory(User $user): LengthAwarePaginator
    {
        return UserEmailChangeHistory::query()
            ->where('user_id', $user->getKey())
            ->latest('requested_at')
            ->paginate(self::ACTIVITY_PAGE_SIZE, ['*'], 'email_changes_page')
            ->withQueryString()
            ->fragment('email-change-history');
    }
}
