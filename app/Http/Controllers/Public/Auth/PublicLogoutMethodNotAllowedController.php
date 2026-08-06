<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Http\Response;

final class PublicLogoutMethodNotAllowedController extends PublicThemeController
{
    /**
     * Reject navigation-based logout without exposing a local debug exception page.
     */
    public function __invoke(ResolveThemeView $themeViews): Response
    {
        return $this->renderThemePageResponse(
            $themeViews,
            'auth.logout-method-not-allowed',
            [],
            Response::HTTP_METHOD_NOT_ALLOWED,
        )->header('Allow', 'POST');
    }
}
