<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\GameAccount\ReadGameAccountDashboard;
use App\Application\GameBan\ReadAccountGameBan;
use App\Application\GameCharacter\Creation\CharacterCreationAccess;
use App\Application\GameCharacter\Deletion\CharacterDeletionAccess;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ViewModels\ShopCurrencyLabel;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use PDOException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class PublicAccountDashboardController extends PublicThemeController
{
    /**
     * Render account and game ownership summaries for the authenticated session.
     *
     * @throws InvalidArgumentException When the default public world configuration is invalid.
     * @throws QueryException|PDOException When the local account data cannot be read.
     */
    public function __invoke(
        Request $request,
        ResolveThemeView $themeViews,
        ReadGameAccountDashboard $gameAccount,
        ReadAccountGameBan $accountBan,
        CharacterCreationAccess $characterCreation,
        CharacterDeletionAccess $characterDeletion,
    ): View {
        /** @var User $user */
        $user = $request->user();

        if ($user->status === PublicUserStatus::Banned) {
            return $this->renderThemePage($themeViews, 'account.ban', ['ban' => $accountBan->forUser($user)]);
        }

        $shopPoints = app(ShopPoints::class)->getBalance($user->id);

        return $this->renderThemePage($themeViews, 'account.dashboard', [
            'shopPoints' => $shopPoints,
            'shopCurrency' => app(ShopCurrencyLabel::class)->getName(),
            'user' => $user,
            'pendingEmailChange' => $this->pendingEmailChange($user),
            'pendingRecoveryKeyChange' => $this->pendingRecoveryKeyChange($user),
            'gameAccount' => $gameAccount->forUser($user),
            'canCreateCharacter' => $characterCreation->available($user),
            'canDeleteCharacters' => $characterDeletion->available($user),
        ]);
    }

    /**
     * Resolve an unexpired authenticated email change for compact identity status.
     */
    private function pendingEmailChange(User $user): ?UserEmailChangeRequest
    {
        /** @var UserEmailChangeRequest|null $changeRequest */
        $changeRequest = $user->emailChangeRequests()
            ->where('status', EmailChangeRequestStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->latest('requested_at')
            ->first();

        return $changeRequest;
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
