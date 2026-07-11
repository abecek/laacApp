<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Support\SupportGuestThreadAccessManager;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

final class PublicGuestSupportShowController extends PublicThemeController
{
    public function __invoke(
        SupportTicket $ticket,
        string $token,
        ResolveThemeView $themeViews,
        SupportGuestThreadAccessManager $guestLinks,
    ): View {
        $this->ensureGuestThreadAccess($ticket, $token, $guestLinks);

        return $this->renderThemePage($themeViews, 'support.show', [
            'ticket' => $ticket,
            'guestThreadToken' => $token,
        ]);
    }

    private function ensureGuestThreadAccess(
        SupportTicket $ticket,
        string $token,
        SupportGuestThreadAccessManager $guestLinks,
    ): void {
        try {
            $guestLinks->resolve($ticket, $token);
        } catch (ValidationException) {
            abort(404);
        }
    }
}
