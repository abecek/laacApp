<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Support\Exceptions\InvalidSupportGuestThreadAccessException;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Support\SupportTicket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

final class PublicGuestSupportShowController extends PublicThemeController
{
    public function __invoke(
        SupportTicket $ticket,
        string $token,
        ResolveThemeView $themeViews,
        SupportGuestThreadAccessManager $guestLinks,
    ): View|Response {
        try {
            $guestLinks->resolve($ticket, $token);
        } catch (InvalidSupportGuestThreadAccessException) {
            return $this->renderThemePageResponse(
                $themeViews,
                'support.link-unavailable',
                ['linkMessage' => InvalidSupportGuestThreadAccessException::PUBLIC_MESSAGE],
                Response::HTTP_NOT_FOUND,
            );
        }

        return $this->renderThemePage($themeViews, 'support.show', [
            'ticket' => $ticket,
            'guestThreadToken' => $token,
        ]);
    }
}
