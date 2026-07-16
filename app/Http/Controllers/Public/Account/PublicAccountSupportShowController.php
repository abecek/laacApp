<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicAccountSupportShowController extends PublicThemeController
{
    /**
     * Render one authenticated user's own support ticket thread without exposing other users' ticket IDs.
     */
    public function __invoke(Request $request, SupportTicket $ticket, ResolveThemeView $themeViews): View
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (int) $ticket->public_user_id === (int) $user->getKey()
            && $ticket->public_access_mode === SupportTicketPublicAccessMode::AccountUser,
            404,
        );

        return $this->renderThemePage($themeViews, 'account.support.show', [
            'ticket' => $ticket,
        ]);
    }
}
